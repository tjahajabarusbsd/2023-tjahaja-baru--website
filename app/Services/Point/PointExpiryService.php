<?php

namespace App\Services\Point;

use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\PointTransaction;
use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use App\Services\Notification\FcmService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kedaluwarsa Point berbasis lot (FIFO) dan pengingat sebelum hangus.
 */
class PointExpiryService
{
    public const REMINDER_CATEGORY = 'Point Expiry';
    public const RULE_KEY = 'point_expiry';

    public function __construct(private readonly FcmService $fcm)
    {
    }

    /**
     * Hanguskan sisa lot earn yang sudah melewati expires_at.
     *
     * @return array<int, array<string, mixed>>
     */
    public function expireDue(?int $userId = null): array
    {
        $expired = [];

        PointTransaction::query()
            ->where('type', 'earn')
            ->where('status', 'active')
            ->where('remaining_points', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->when($userId !== null, fn ($query) => $query->where('user_public_id', $userId))
            ->chunkById(100, function ($lots) use (&$expired) {
                foreach ($lots as $lot) {
                    try {
                        $result = $this->expireLot((int) $lot->id);

                        if ($result) {
                            $expired[] = $result;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Gagal memproses kedaluwarsa Point', [
                            'lot_id' => $lot->id,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $expired;
    }

    /**
     * Kirim pengingat Point akan hangus (H-30 dan H-7, bisa diatur di config).
     *
     * @return array<int, array<string, mixed>>
     */
    public function sendDueReminders(?int $userId = null): array
    {
        $thresholds = array_values(array_map('intval', (array) config('points.expiry_reminder_days', [30, 7])));
        $thresholds = array_values(array_filter($thresholds, fn ($day) => $day > 0));

        if ($thresholds === []) {
            return [];
        }

        $maxDays = max($thresholds);
        $today = now()->startOfDay();

        $lots = PointTransaction::query()
            ->where('type', 'earn')
            ->where('status', 'active')
            ->where('remaining_points', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', $today->copy()->addDays($maxDays)->endOfDay())
            ->when($userId !== null, fn ($query) => $query->where('user_public_id', $userId))
            ->orderBy('id')
            ->get(['id', 'user_public_id', 'remaining_points', 'expires_at']);

        $groups = [];

        foreach ($lots as $lot) {
            $expiryDate = $lot->expires_at->toDateString();
            $daysLeft = (int) $today->diffInDays($lot->expires_at->copy()->startOfDay(), false);

            if ($daysLeft < 0) {
                continue;
            }

            $eligible = array_values(array_filter($thresholds, fn ($threshold) => $daysLeft <= $threshold));

            if ($eligible === []) {
                continue;
            }

            // Pilih tahap terdekat: 20 hari -> 30, 5 hari -> 7.
            $stage = min($eligible);
            $groupKey = $lot->user_public_id . '|' . $expiryDate . '|' . $stage;

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'user_public_id' => (int) $lot->user_public_id,
                    'expiry_date' => $expiryDate,
                    'stage' => $stage,
                    'points' => 0,
                ];
            }

            $groups[$groupKey]['points'] += (int) $lot->remaining_points;
        }

        $sent = [];

        foreach ($groups as $group) {
            $result = $this->sendReminder($group);

            if ($result) {
                $sent[] = $result;
            }
        }

        return $sent;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function expireLot(int $lotId): ?array
    {
        return DB::transaction(function () use ($lotId) {
            $lot = PointTransaction::where('id', $lotId)->lockForUpdate()->first();

            if (! $lot || $lot->type !== 'earn' || $lot->status !== 'active') {
                return null;
            }

            if (! $lot->expires_at || $lot->expires_at->isFuture()) {
                return null;
            }

            $remaining = (int) $lot->remaining_points;

            if ($remaining <= 0) {
                return null;
            }

            $idempotencyKey = 'expire:' . $lot->id;

            if (PointTransaction::where('idempotency_key', $idempotencyKey)->exists()) {
                return null;
            }

            $profile = UserPublicProfile::where('user_public_id', $lot->user_public_id)
                ->lockForUpdate()
                ->first();

            if (! $profile) {
                return null;
            }

            // Jaga saldo tidak negatif bila ada data lama yang tidak sinkron.
            $actual = min($remaining, max(0, (int) $profile->total_points));

            if ($actual <= 0) {
                Log::warning('Lot kedaluwarsa dilewati karena saldo profil tidak cukup', [
                    'lot_id' => $lot->id,
                    'remaining' => $remaining,
                    'profile_total_points' => (int) $profile->total_points,
                ]);

                return null;
            }

            $note = 'Point kedaluwarsa dari transaksi #' . $lot->id
                . ' (' . $lot->expires_at->format('d/m/Y') . ').';

            $transaction = PointTransaction::create([
                'user_public_id' => $lot->user_public_id,
                'type' => 'expire',
                'status' => 'active',
                'points' => -$actual,
                'remaining_points' => 0,
                'rule_key' => self::RULE_KEY,
                'source_type' => PointTransaction::class,
                'source_id' => $lot->id,
                'merchant_id' => null,
                'idempotency_key' => $idempotencyKey,
                'count_toward_cap' => false,
                'expires_at' => null,
                'note' => $note,
            ]);

            ActivityLog::create([
                'user_public_id' => $lot->user_public_id,
                'source_type' => PointTransaction::class,
                'source_id' => $transaction->id,
                'type' => 'Kedaluwarsa',
                'title' => 'Point kedaluwarsa',
                'description' => $note,
                'points' => -$actual,
                'activity_date' => now(),
            ]);

            $profile->decrement('total_points', $actual);

            $lot->forceFill([
                'remaining_points' => 0,
                'status' => 'expired',
            ])->save();

            return [
                'user_public_id' => (int) $lot->user_public_id,
                'lot_id' => (int) $lot->id,
                'points' => $actual,
                'transaction_id' => (int) $transaction->id,
            ];
        });
    }

    /**
     * @param  array{user_public_id:int, expiry_date:string, stage:int, points:int}  $group
     * @return array<string, mixed>|null
     */
    private function sendReminder(array $group): ?array
    {
        $user = UserPublic::find($group['user_public_id']);

        if (! $user) {
            return null;
        }

        $stageKey = $group['stage'] . ':' . $group['expiry_date'];

        $alreadySent = Notification::query()
            ->where('source_type', UserPublic::class)
            ->where('source_id', $user->id)
            ->where('category', self::REMINDER_CATEGORY)
            ->where('reminder_stage', $stageKey)
            ->exists();

        if ($alreadySent) {
            return null;
        }

        $title = 'Point akan hangus ' . $group['stage'] . ' hari lagi';
        $description = number_format($group['points'], 0, ',', '.')
            . ' Point akan hangus pada ' . $this->formatDate($group['expiry_date'])
            . '. Tukar sebelum tanggal tersebut.';

        try {
            DB::transaction(function () use ($group, $user, $stageKey, $title, $description) {
                Notification::create([
                    'user_public_id' => $user->id,
                    'source_type' => UserPublic::class,
                    'source_id' => $user->id,
                    'category' => self::REMINDER_CATEGORY,
                    'reminder_stage' => $stageKey,
                    'title' => $title,
                    'description' => $description,
                    'is_read' => false,
                ]);
            });
        } catch (QueryException $e) {
            // Unique index menahan duplikat saat scheduler berjalan bersamaan.
            Log::info('Pengingat kedaluwarsa Point sudah pernah dikirim, dilewati.', [
                'user_id' => $user->id,
                'stage' => $stageKey,
            ]);

            return null;
        }

        if (filled($user->fcm_token)) {
            $this->fcm->send(
                $user->fcm_token,
                $title,
                $description,
                [
                    'type' => 'point_expiry',
                    'stage' => (string) $group['stage'],
                    'expiry_date' => $group['expiry_date'],
                    'points' => (string) $group['points'],
                ]
            );
        }

        return [
            'user_public_id' => $user->id,
            'stage' => $group['stage'],
            'expiry_date' => $group['expiry_date'],
            'points' => $group['points'],
        ];
    }

    private function formatDate(string $date): string
    {
        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $carbon = \Carbon\Carbon::parse($date);

        return $carbon->day . ' ' . $months[$carbon->month] . ' ' . $carbon->year;
    }
}
