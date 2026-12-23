<?php

namespace App\Services\Loyalty;

use App\Models\Notification;
use App\Models\UserLoyaltyLevelLog;
use App\Models\UserLoyaltyState;
use App\Models\UserPublic;
use App\Services\LoyaltyService;
use App\Services\Notification\FcmService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Level loyalitas: state per user, naik/turun level, jaminan 12 bulan,
 * peringatan H-60/H-30, dan riwayat perubahan level.
 */
class LoyaltyLevelService
{
    public const NOTIFICATION_CATEGORY = 'Level';
    public const REVIEW_MONTHS = 12;

    public function __construct(private readonly FcmService $fcm)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function tiers(): array
    {
        return (array) config('loyalty.tiers', []);
    }

    /**
     * @return array<string, mixed>
     */
    public function tierBySlug(?string $slug): array
    {
        $tiers = $this->tiers();

        foreach ($tiers as $tier) {
            if (($tier['slug'] ?? null) === $slug) {
                return $tier;
            }
        }

        return $tiers[0] ?? [
            'slug' => 'bronze',
            'name' => 'Bronze',
            'min_points' => 0,
            'max_points' => null,
            'min_transactions' => 0,
            'min_ontime_services' => 0,
            'shop_multiplier' => 1.0,
            'color' => '#B08D57',
            'voucher_service' => 0,
            'benefits' => [],
        ];
    }

    public function rank(?string $slug): int
    {
        $tiers = $this->tiers();

        foreach ($tiers as $index => $tier) {
            if (($tier['slug'] ?? null) === $slug) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function tierForStats(int $points, int $transactions, int $services): array
    {
        $tiers = $this->tiers();

        foreach (array_reverse($tiers) as $tier) {
            if (
                $points >= (int) ($tier['min_points'] ?? 0)
                && $transactions >= (int) ($tier['min_transactions'] ?? 0)
                && $services >= (int) ($tier['min_ontime_services'] ?? 0)
            ) {
                return $tier;
            }
        }

        return $this->tierBySlug('bronze');
    }

    /**
     * @return array{points_12m:int, transactions_12m:int, ontime_services_12m:int, breakdown:array<string, int>}
     */
    public function stats(UserPublic $user, ?Carbon $since = null): array
    {
        $since = $since ?: now()->subMonths(self::REVIEW_MONTHS);
        $breakdown = LoyaltyService::verifiedTransactionsBreakdown($user, $since);

        return [
            'points_12m' => LoyaltyService::earnedLast12Months($user, $since),
            'transactions_12m' => (int) $breakdown['total'],
            'ontime_services_12m' => LoyaltyService::ontimeServicesLast12Months($user, $since),
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Pastikan state ada, perbarui snapshot, dan naikkan level secara langsung
     * bila syarat level lebih tinggi sudah terpenuhi. Tidak menurunkan level;
     * penurunan hanya terjadi saat review 12 bulan (reviewIfDue).
     *
     * @return array{state:UserLoyaltyState, stats:array<string, mixed>, created:bool, upgraded:bool, action:string}
     */
    public function evaluate(UserPublic $user, string $reason = 'auto'): array
    {
        $notifyUpgrade = false;
        $targetTier = null;

        $result = DB::transaction(function () use ($user, $reason, &$notifyUpgrade, &$targetTier) {
            $now = now();
            $state = UserLoyaltyState::where('user_public_id', $user->id)
                ->lockForUpdate()
                ->first();

            $stats = $this->stats($user);
            $target = $this->tierForStats(
                $stats['points_12m'],
                $stats['transactions_12m'],
                $stats['ontime_services_12m']
            );

            $snapshot = [
                'points_12m' => $stats['points_12m'],
                'transactions_12m' => $stats['transactions_12m'],
                'ontime_services_12m' => $stats['ontime_services_12m'],
            ];

            if (! $state) {
                $state = UserLoyaltyState::create(array_merge($snapshot, [
                    'user_public_id' => $user->id,
                    'level_slug' => $target['slug'],
                    'achieved_at' => $now,
                    'review_at' => $now->copy()->addMonths(self::REVIEW_MONTHS),
                ]));

                $createdReason = $reason === 'auto' ? 'init' : $reason;
                $this->logChange($user, null, $target['slug'], $createdReason);

                return [
                    'state' => $state,
                    'stats' => $stats,
                    'created' => true,
                    'upgraded' => $target['slug'] !== 'bronze',
                    'action' => 'init',
                ];
            }

            $oldSlug = (string) $state->level_slug;

            if ($this->rank($target['slug']) > $this->rank($oldSlug)) {
                $state->forceFill(array_merge($snapshot, [
                    'level_slug' => $target['slug'],
                    'achieved_at' => $now,
                    'review_at' => $now->copy()->addMonths(self::REVIEW_MONTHS),
                    'warned_60_at' => null,
                    'warned_30_at' => null,
                ]))->save();

                $this->logChange($user, $oldSlug, $target['slug'], 'upgrade');
                $notifyUpgrade = true;
                $targetTier = $target;

                return [
                    'state' => $state,
                    'stats' => $stats,
                    'created' => false,
                    'upgraded' => true,
                    'action' => 'upgrade',
                ];
            }

            $state->fill($snapshot);
            if ($state->isDirty()) {
                $state->save();
            }

            return [
                'state' => $state,
                'stats' => $stats,
                'created' => false,
                'upgraded' => false,
                'action' => 'none',
            ];
        });

        if ($notifyUpgrade && $targetTier) {
            $this->notifyUpgrade($user, $targetTier);
        }

        return $result;
    }

    /**
     * Evaluasi level saat review_at tercapai. Syarat masih terpenuhi ->
     * perpanjang 12 bulan; tidak terpenuhi -> turun satu tingkat.
     *
     * @return array{action:string, state:UserLoyaltyState|null, stats?:array<string, mixed>}
     */
    public function reviewIfDue(UserPublic $user, ?Carbon $now = null): array
    {
        $now = $now ?: now();

        // Naik level lebih dulu bila ternyata syarat level atas sudah terpenuhi.
        $evaluated = $this->evaluate($user, 'review');
        if ($evaluated['upgraded'] || $evaluated['created']) {
            return ['action' => $evaluated['action'], 'state' => $evaluated['state'], 'stats' => $evaluated['stats']];
        }

        $notifyDowngrade = null;

        $result = DB::transaction(function () use ($user, $now, &$notifyDowngrade) {
            $state = UserLoyaltyState::where('user_public_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $state || ! $state->review_at || $now->lt($state->review_at)) {
                return ['action' => 'none', 'state' => $state];
            }

            $stats = $this->stats($user, $now->copy()->subMonths(self::REVIEW_MONTHS));
            $snapshot = [
                'points_12m' => $stats['points_12m'],
                'transactions_12m' => $stats['transactions_12m'],
                'ontime_services_12m' => $stats['ontime_services_12m'],
            ];
            $tier = $this->tierBySlug($state->level_slug);
            $oldSlug = (string) $state->level_slug;

            if ($this->meetsLevel($stats, $tier)) {
                $state->forceFill(array_merge($snapshot, [
                    'review_at' => $now->copy()->addMonths(self::REVIEW_MONTHS),
                    'warned_60_at' => null,
                    'warned_30_at' => null,
                ]))->save();

                $this->logChange($user, $oldSlug, $oldSlug, 'review_extended');

                return ['action' => 'review_extended', 'state' => $state, 'stats' => $stats];
            }

            $newSlug = $this->downgradeOne($oldSlug);

            $state->forceFill(array_merge($snapshot, [
                'level_slug' => $newSlug,
                'achieved_at' => $now,
                'review_at' => $now->copy()->addMonths(self::REVIEW_MONTHS),
                'warned_60_at' => null,
                'warned_30_at' => null,
            ]))->save();

            $this->logChange($user, $oldSlug, $newSlug, 'downgrade');
            $notifyDowngrade = [
                'old_tier' => $tier,
                'new_tier' => $this->tierBySlug($newSlug),
                'stats' => $stats,
            ];

            return ['action' => 'downgrade', 'state' => $state, 'stats' => $stats];
        });

        if ($notifyDowngrade) {
            $this->notifyDowngrade($user, $notifyDowngrade['old_tier'], $notifyDowngrade['new_tier'], $notifyDowngrade['stats']);
        }

        return $result;
    }

    /**
     * Kirim peringatan H-60 / H-30 sebelum review bila masih ada kekurangan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sendWarningsIfDue(UserPublic $user, ?Carbon $now = null): array
    {
        $now = $now ?: now();
        $state = UserLoyaltyState::where('user_public_id', $user->id)->first();

        if (! $state || ! $state->review_at || $state->review_at->lte($now)) {
            return [];
        }

        if ($this->rank($state->level_slug) === 0) {
            return [];
        }

        $daysLeft = (int) $now->copy()->startOfDay()
            ->diffInDays($state->review_at->copy()->startOfDay(), false);

        if ($daysLeft < 0) {
            return [];
        }

        $thresholds = array_values(array_filter(array_map(
            'intval',
            (array) config('loyalty.level_review_warning_days', [60, 30])
        ), fn ($day) => $day > 0));

        $eligible = array_values(array_filter($thresholds, fn ($threshold) => $daysLeft <= $threshold));

        if ($eligible === []) {
            return [];
        }

        // Tahap terdekat: 45 hari -> H-60, 20 hari -> H-30.
        $stage = min($eligible);
        $field = $stage >= 60 ? 'warned_60_at' : 'warned_30_at';

        if ($state->{$field}) {
            return [];
        }

        $tier = $this->tierBySlug($state->level_slug);
        $stats = $this->stats($user);
        $shortages = $this->shortages($tier, $stats);

        if ($shortages['points'] <= 0 && $shortages['transactions'] <= 0 && $shortages['services'] <= 0) {
            return [];
        }

        $stageKey = $stage . ':' . $state->review_at->toDateString();
        $alreadySent = Notification::query()
            ->where('source_type', UserPublic::class)
            ->where('source_id', $user->id)
            ->where('category', self::NOTIFICATION_CATEGORY)
            ->where('reminder_stage', $stageKey)
            ->exists();

        if ($alreadySent) {
            $state->forceFill([$field => $now])->saveQuietly();

            return [];
        }

        $title = 'Level ' . $tier['name'] . ' akan ditinjau '
            . ($daysLeft <= 0 ? 'hari ini' : $daysLeft . ' hari lagi');
        $description = 'Kurang ' . $this->shortageText($tier, $stats)
            . ' agar level ' . $tier['name'] . ' tetap terjaga pada '
            . $this->formatDate($state->review_at->toDateString()) . '.';

        try {
            DB::transaction(function () use ($user, $state, $field, $stageKey, $title, $description, $now) {
                Notification::create([
                    'user_public_id' => $user->id,
                    'source_type' => UserPublic::class,
                    'source_id' => $user->id,
                    'category' => self::NOTIFICATION_CATEGORY,
                    'reminder_stage' => $stageKey,
                    'title' => $title,
                    'description' => $description,
                    'is_read' => false,
                ]);

                $state->forceFill([$field => $now])->save();
            });
        } catch (QueryException $e) {
            Log::info('Peringatan review level sudah pernah dikirim, dilewati.', [
                'user_id' => $user->id,
                'stage' => $stageKey,
            ]);

            return [];
        }

        $this->sendFcm($user, $title, $description, [
            'type' => 'loyalty_level',
            'event' => 'review_warning',
            'stage' => (string) $stage,
            'level' => $tier['slug'],
        ]);

        return [[
            'user_public_id' => $user->id,
            'stage' => $stage,
            'level' => $tier['slug'],
            'review_at' => $state->review_at->toDateString(),
        ]];
    }

    /**
     * Bentuk membership untuk AccountResource / endpoint akun.
     *
     * @return array<string, mixed>
     */
    public function membershipFor(UserPublic $user): array
    {
        $state = $this->evaluate($user)['state'];
        $tier = $this->tierBySlug($state->level_slug);
        $profile = $user->profile;

        return [
            'tier' => $tier['name'],
            'slug' => $tier['slug'] ?? strtolower($tier['name']),
            'points' => (int) (optional($profile)->total_points ?? 0),
            'life_time_points' => LoyaltyService::earnedLast12Months($user),
            'color' => $tier['color'],
            'voucher_service' => $tier['voucher_service'],
            'achieved_at' => optional($state->achieved_at)->toDateString(),
            'review_at' => optional($state->review_at)->toDateString(),
        ];
    }

    /**
     * Kekurangan syarat untuk level tertentu.
     *
     * @param  array<string, mixed>  $tier
     * @param  array<string, mixed>  $stats
     * @return array{points:int, transactions:int, services:int}
     */
    public function shortages(array $tier, array $stats): array
    {
        return [
            'points' => max(0, (int) ($tier['min_points'] ?? 0) - (int) ($stats['points_12m'] ?? 0)),
            'transactions' => max(0, (int) ($tier['min_transactions'] ?? 0) - (int) ($stats['transactions_12m'] ?? 0)),
            'services' => max(0, (int) ($tier['min_ontime_services'] ?? 0) - (int) ($stats['ontime_services_12m'] ?? 0)),
        ];
    }

    /**
     * @param  array<string, mixed>  $tier
     * @param  array<string, mixed>  $stats
     */
    private function meetsLevel(array $stats, array $tier): bool
    {
        return (int) ($stats['points_12m'] ?? 0) >= (int) ($tier['min_points'] ?? 0)
            && (int) ($stats['transactions_12m'] ?? 0) >= (int) ($tier['min_transactions'] ?? 0)
            && (int) ($stats['ontime_services_12m'] ?? 0) >= (int) ($tier['min_ontime_services'] ?? 0);
    }

    private function downgradeOne(string $currentSlug): string
    {
        $rank = $this->rank($currentSlug);

        if ($rank <= 0) {
            return $this->tierBySlug('bronze')['slug'];
        }

        $tiers = $this->tiers();

        return $tiers[$rank - 1]['slug'];
    }

    private function logChange(UserPublic $user, ?string $from, string $to, string $reason): void
    {
        UserLoyaltyLevelLog::create([
            'user_public_id' => $user->id,
            'from_level' => $from,
            'to_level' => $to,
            'reason' => $reason,
        ]);
    }

    /**
     * @param  array<string, mixed>  $tier
     */
    private function notifyUpgrade(UserPublic $user, array $tier): void
    {
        $title = 'Naik ke level ' . $tier['name'];
        $description = 'Selamat! Kamu sekarang di level ' . $tier['name']
            . '. Level ini dijamin sampai ' . $this->formatDate(now()->addMonths(self::REVIEW_MONTHS)->toDateString()) . '.';

        try {
            Notification::create([
                'user_public_id' => $user->id,
                'source_type' => UserPublic::class,
                'source_id' => $user->id,
                'category' => self::NOTIFICATION_CATEGORY,
                'title' => $title,
                'description' => $description,
                'is_read' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi naik level', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }

        $this->sendFcm($user, $title, $description, [
            'type' => 'loyalty_level',
            'event' => 'upgrade',
            'level' => $tier['slug'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $oldTier
     * @param  array<string, mixed>  $newTier
     * @param  array<string, mixed>  $stats
     */
    private function notifyDowngrade(UserPublic $user, array $oldTier, array $newTier, array $stats): void
    {
        $title = 'Level turun ke ' . $newTier['name'];
        $description = 'Syarat level ' . $oldTier['name'] . ' belum terpenuhi saat review. '
            . 'Kamu turun satu tingkat ke ' . $newTier['name'] . '. Kekurangan: '
            . $this->shortageText($oldTier, $stats) . '.';

        try {
            Notification::create([
                'user_public_id' => $user->id,
                'source_type' => UserPublic::class,
                'source_id' => $user->id,
                'category' => self::NOTIFICATION_CATEGORY,
                'title' => $title,
                'description' => $description,
                'is_read' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi turun level', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }

        $this->sendFcm($user, $title, $description, [
            'type' => 'loyalty_level',
            'event' => 'downgrade',
            'level' => $newTier['slug'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $tier
     * @param  array<string, mixed>  $stats
     */
    private function shortageText(array $tier, array $stats): string
    {
        $shortages = $this->shortages($tier, $stats);
        $parts = [];

        if ($shortages['points'] > 0) {
            $parts[] = number_format($shortages['points'], 0, ',', '.') . ' Point';
        }
        if ($shortages['transactions'] > 0) {
            $parts[] = $shortages['transactions'] . ' transaksi terverifikasi';
        }
        if ($shortages['services'] > 0) {
            $parts[] = $shortages['services'] . ' servis tepat waktu';
        }

        if ($parts === []) {
            return 'tidak ada';
        }

        if (count($parts) === 1) {
            return $parts[0];
        }

        $last = array_pop($parts);

        return implode(', ', $parts) . ' dan ' . $last;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendFcm(UserPublic $user, string $title, string $body, array $data): void
    {
        if (! filled($user->fcm_token)) {
            return;
        }

        try {
            $this->fcm->send($user->fcm_token, $title, $body, $data);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim FCM level loyalitas', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function formatDate(string $date): string
    {
        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $carbon = Carbon::parse($date);

        return $carbon->day . ' ' . $months[$carbon->month] . ' ' . $carbon->year;
    }
}
