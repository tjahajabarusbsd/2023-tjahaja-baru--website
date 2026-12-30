<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\PointTransaction;
use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use App\Services\Loyalty\LoyaltyLevelService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Satu-satunya pintu untuk mengubah saldo Point.
 *
 * Semua mutasi ditulis ke `point_transactions`; kolom
 * `user_public_profiles.total_points` hanya cache yang diperbarui di
 * transaksi yang sama. Controller tidak boleh increment/decrement langsung.
 */
class PointService
{
    public const RULE_CHECKIN = 'daily_checkin';
    public const RULE_QR_SCAN = 'qr_scan';
    public const RULE_REDEEM = 'voucher_redeem';
    public const RULE_EVENT_CHECKIN = 'event_checkin';
    public const RULE_SERVICE_ONTIME = 'ontime_service';
    public const RULE_PROFILE_COMPLETE = 'profile_complete';
    public const RULE_WEEKLY_MISSION = 'weekly_mission';
    public const RULE_RECEIPT_TRANSACTION = 'receipt_transaction';
    public const RULE_IDENTITY_VERIFIED = 'identity_verified';
    public const RULE_REFERRAL_SIGNUP = 'referral_signup';
    public const RULE_REFERRAL_STU = 'referral_stu';

    public function award(UserPublic $user, int $points, string $ruleKey, array $options = []): array
    {
        if ($points <= 0) {
            return $this->result(0, $user, false, false, null);
        }

        $run = function () use ($user, $points, $ruleKey, $options) {
            $idempotencyKey = $options['idempotency_key'] ?? null;

            if ($idempotencyKey) {
                $existing = PointTransaction::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $this->result(0, $user, false, true, $existing);
                }
            }

            $countTowardCap = (bool) ($options['count_toward_cap'] ?? true);
            $awarded = $points;
            $capped = false;

            if ($countTowardCap) {
                $remaining = max(0, $this->dailyCap() - $this->dailyUsed($user));
                if ($awarded > $remaining) {
                    $awarded = $remaining;
                    $capped = true;
                }
            }

            if ($awarded <= 0) {
                return $this->result(0, $user, true, false, null);
            }

            $source = $options['source'] ?? null;
            $status = $options['status'] ?? 'active';
            $expiresAt = $status === 'active'
                ? ($options['expires_at'] ?? now()->addMonths((int) config('points.expiry_months', 12)))
                : null;

            $transaction = null;

            try {
                $transaction = PointTransaction::create([
                    'user_public_id' => $user->id,
                    'type' => 'earn',
                    'status' => $status,
                    'points' => $awarded,
                    'remaining_points' => $status === 'active' ? $awarded : 0,
                    'rule_key' => $ruleKey,
                    'source_type' => $source ? get_class($source) : null,
                    'source_id' => $source?->getKey(),
                    'merchant_id' => $options['merchant_id'] ?? null,
                    'idempotency_key' => $idempotencyKey ?: $this->fallbackKey($ruleKey, $user),
                    'count_toward_cap' => $countTowardCap,
                    'expires_at' => $expiresAt,
                    'note' => $options['note'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Dua request bersamaan dengan idempotency key yang sama.
                if ($e->getCode() === '23000' && $idempotencyKey) {
                    $existing = PointTransaction::where('idempotency_key', $idempotencyKey)->first();
                    if ($existing) {
                        return $this->result(0, $user, false, true, $existing);
                    }
                }

                throw $e;
            }

            // Point pending (mis. struk menunggu konfirmasi kasir) belum
            // boleh menambah saldo maupun riwayat aktivitas.
            if ($status !== 'pending') {
                $this->applyToProfile($user, $awarded);

                ActivityLog::create([
                    'user_public_id' => $user->id,
                    'source_type' => PointTransaction::class,
                    'source_id' => $transaction->id,
                    'type' => $options['activity_type'] ?? $this->activityType($ruleKey),
                    'title' => $options['title'] ?? $this->title($ruleKey),
                    'description' => $options['note'] ?? null,
                    'points' => $awarded,
                    'activity_date' => now(),
                ]);
            }

            $res = $this->result($awarded, $user, $capped, false, $transaction);
            $res['pending'] = $status === 'pending';

            return $res;
        };

        $result = DB::transactionLevel() > 0 ? $run() : DB::transaction($run);

        if (($result['awarded'] ?? 0) > 0 && empty($result['pending'])) {
            $this->evaluateLevel($user);
            $this->qualifyReferralActivity($user, $ruleKey);
        }

        return $result;
    }

    /**
     * Aktifkan Point yang sebelumnya berstatus pending (mis. konfirmasi kasir
     * untuk struk belanja). Saldo baru bertambah di langkah ini.
     *
     * @return array{activated:int, duplicate:bool, transaction_id:?int, balance:int}
     */
    public function activatePending(PointTransaction $transaction, array $options = []): array
    {
        $run = function () use ($transaction, $options) {
            /** @var PointTransaction|null $locked */
            $locked = PointTransaction::where('id', $transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return ['activated' => 0, 'duplicate' => true, 'transaction_id' => null, 'balance' => 0];
            }

            if ($locked->status !== 'pending') {
                $user = $locked->user;

                return [
                    'activated' => 0,
                    'duplicate' => true,
                    'transaction_id' => $locked->id,
                    'balance' => $user ? $this->balance($user) : 0,
                ];
            }

            $user = $locked->user;

            if (! $user) {
                throw new \RuntimeException('Pengguna Point tidak ditemukan', 404);
            }

            $points = (int) $locked->points;

            $locked->forceFill([
                'status' => 'active',
                'remaining_points' => $points,
                'expires_at' => $options['expires_at'] ?? now()->addMonths((int) config('points.expiry_months', 12)),
                'note' => $options['note'] ?? $locked->note,
            ])->save();

            $this->applyToProfile($user, $points);

            ActivityLog::create([
                'user_public_id' => $user->id,
                'source_type' => PointTransaction::class,
                'source_id' => $locked->id,
                'type' => $options['activity_type'] ?? $this->activityType($locked->rule_key),
                'title' => $options['title'] ?? $this->title($locked->rule_key),
                'description' => $options['note'] ?? $locked->note,
                'points' => $points,
                'activity_date' => now(),
            ]);

            return [
                'activated' => $points,
                'duplicate' => false,
                'transaction_id' => $locked->id,
                'balance' => $this->balance($user),
            ];
        };

        $result = DB::transactionLevel() > 0 ? $run() : DB::transaction($run);

        if (($result['activated'] ?? 0) > 0) {
            $tx = PointTransaction::find($result['transaction_id']);

            if ($tx && $tx->user) {
                $this->evaluateLevel($tx->user);
                $this->qualifyReferralActivity($tx->user, (string) $tx->rule_key);
            }
        }

        return $result;
    }

    /**
     * Batalkan Point pending (belum pernah masuk saldo): baris ledger dihapus.
     */
    public function cancelPending(PointTransaction $transaction): bool
    {
        $run = function () use ($transaction) {
            /** @var PointTransaction|null $locked */
            $locked = PointTransaction::where('id', $transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->status !== 'pending') {
                return false;
            }

            $locked->delete();

            return true;
        };

        return DB::transactionLevel() > 0 ? $run() : DB::transaction($run);
    }

    /**
     * Potong saldo untuk penukaran voucher.
     *
     * @throws \RuntimeException bila saldo tidak cukup (code 400).
     */
    public function spend(UserPublic $user, int $points, array $options = []): array
    {
        if ($points <= 0) {
            throw new \RuntimeException('Jumlah Point tidak valid', 400);
        }

        $run = function () use ($user, $points, $options) {
            $idempotencyKey = $options['idempotency_key'] ?? null;

            if ($idempotencyKey) {
                $existing = PointTransaction::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return [
                        'spent' => 0,
                        'duplicate' => true,
                        'transaction_id' => $existing->id,
                        'balance' => $this->balance($user),
                    ];
                }
            }

            /** @var UserPublicProfile|null $profile */
            $profile = UserPublicProfile::where('user_public_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$profile) {
                throw new \RuntimeException('Profil pengguna tidak ditemukan', 404);
            }

            if ((int) $profile->total_points < $points) {
                throw new \RuntimeException('Poin tidak cukup', 400);
            }

            $lots = $this->availableLots($user);
            $available = (int) $lots->sum('remaining_points');

            if ($available < $points) {
                throw new \RuntimeException('Poin tidak cukup', 400);
            }

            $remainingToConsume = $points;
            foreach ($lots as $lot) {
                if ($remainingToConsume <= 0) {
                    break;
                }

                $take = min((int) $lot->remaining_points, $remainingToConsume);

                if ($take <= 0) {
                    continue;
                }

                $lot->decrement('remaining_points', $take);
                $remainingToConsume -= $take;
            }

            $source = $options['source'] ?? null;

            try {
                $transaction = PointTransaction::create([
                    'user_public_id' => $user->id,
                    'type' => 'redeem',
                    'status' => 'active',
                    'points' => -$points,
                    'remaining_points' => 0,
                    'rule_key' => $options['rule_key'] ?? self::RULE_REDEEM,
                    'source_type' => $source ? get_class($source) : null,
                    'source_id' => $source?->getKey(),
                    'merchant_id' => $options['merchant_id'] ?? null,
                    'idempotency_key' => $idempotencyKey ?: $this->fallbackKey(self::RULE_REDEEM, $user),
                    'count_toward_cap' => false,
                    'expires_at' => null,
                    'note' => $options['note'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() === '23000' && $idempotencyKey) {
                    $existing = PointTransaction::where('idempotency_key', $idempotencyKey)->first();
                    if ($existing) {
                        return [
                            'spent' => 0,
                            'duplicate' => true,
                            'transaction_id' => $existing->id,
                            'balance' => $this->balance($user),
                        ];
                    }
                }

                throw $e;
            }

            $profile->decrement('total_points', $points);

            ActivityLog::create([
                'user_public_id' => $user->id,
                'source_type' => PointTransaction::class,
                'source_id' => $transaction->id,
                'type' => 'Hadiah',
                'title' => $options['title'] ?? 'Tukar Point',
                'description' => $options['note'] ?? null,
                'points' => -$points,
                'activity_date' => now(),
            ]);

            return [
                'spent' => $points,
                'duplicate' => false,
                'transaction_id' => $transaction->id,
                'balance' => $this->balance($user),
            ];
        };

        return DB::transactionLevel() > 0 ? $run() : DB::transaction($run);
    }

    /**
     * Membatalkan Point yang sudah diberikan (mis. ulasan palsu dihapus).
     * Saldo dipotong maksimal sebesar saldo yang ada; lifetime ikut dikoreksi.
     */
    public function reverse(UserPublic $user, int $points, array $options = []): array
    {
        if ($points <= 0) {
            return ['reversed' => 0, 'duplicate' => false, 'balance' => $this->balance($user)];
        }

        $run = function () use ($user, $points, $options) {
            $idempotencyKey = $options['idempotency_key'] ?? null;

            if ($idempotencyKey && PointTransaction::where('idempotency_key', $idempotencyKey)->exists()) {
                return ['reversed' => 0, 'duplicate' => true, 'balance' => $this->balance($user)];
            }

            /** @var UserPublicProfile|null $profile */
            $profile = UserPublicProfile::where('user_public_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $profile) {
                throw new \RuntimeException('Profil pengguna tidak ditemukan', 404);
            }

            $target = null;
            if (! empty($options['target_transaction_id'])) {
                $target = PointTransaction::where('id', (int) $options['target_transaction_id'])
                    ->where('user_public_id', $user->id)
                    ->where('type', 'earn')
                    ->lockForUpdate()
                    ->first();

                // Lot yang sudah kedaluwarsa tidak boleh memotong saldo baru.
                if ($target && $target->status === 'expired') {
                    return ['reversed' => 0, 'duplicate' => false, 'balance' => $this->balance($user)];
                }
            }

            $actual = min($points, max(0, (int) $profile->total_points));

            if ($actual <= 0) {
                return ['reversed' => 0, 'duplicate' => false, 'balance' => 0];
            }

            $lots = collect();
            if ($target && $target->status === 'active' && (int) $target->remaining_points > 0) {
                $lots->push($target);
            }
            $lots = $lots->concat($this->availableLots($user, $target?->id));

            $available = (int) $lots->sum('remaining_points');
            $actual = min($actual, $available);

            if ($actual <= 0) {
                return ['reversed' => 0, 'duplicate' => false, 'balance' => $this->balance($user)];
            }

            $remainingToConsume = $actual;
            foreach ($lots as $lot) {
                if ($remainingToConsume <= 0) {
                    break;
                }

                $take = min((int) $lot->remaining_points, $remainingToConsume);

                if ($take <= 0) {
                    continue;
                }

                $lot->decrement('remaining_points', $take);
                $remainingToConsume -= $take;
            }

            $source = $options['source'] ?? null;

            $transaction = PointTransaction::create([
                'user_public_id' => $user->id,
                'type' => 'adjustment',
                'status' => 'active',
                'points' => -$actual,
                'remaining_points' => 0,
                'rule_key' => $options['rule_key'] ?? 'adjustment',
                'source_type' => $source ? get_class($source) : null,
                'source_id' => $source?->getKey(),
                'merchant_id' => null,
                'idempotency_key' => $idempotencyKey ?: $this->fallbackKey('adjustment', $user),
                'count_toward_cap' => false,
                'expires_at' => null,
                'note' => $options['note'] ?? $options['title'] ?? null,
            ]);

            $profile->decrement('total_points', $actual);
            $profile->decrement('lifetime_points', $actual);

            ActivityLog::create([
                'user_public_id' => $user->id,
                'source_type' => PointTransaction::class,
                'source_id' => $transaction->id,
                'type' => $options['activity_type'] ?? 'Penyesuaian',
                'title' => $options['title'] ?? 'Pembatalan Point',
                'description' => $options['note'] ?? null,
                'points' => -$actual,
                'activity_date' => now(),
            ]);

            return ['reversed' => $actual, 'duplicate' => false, 'balance' => $this->balance($user)];
        };

        $result = DB::transactionLevel() > 0 ? $run() : DB::transaction($run);

        if (($result['reversed'] ?? 0) > 0) {
            $this->evaluateLevel($user);
        }

        return $result;
    }

    public function balance(UserPublic $user): int
    {
        return (int) UserPublicProfile::where('user_public_id', $user->id)
            ->value('total_points');
    }

    public function dailyUsed(UserPublic $user): int
    {
        return (int) PointTransaction::where('user_public_id', $user->id)
            ->where('type', 'earn')
            ->whereIn('status', ['active', 'pending'])
            ->where('count_toward_cap', true)
            ->whereDate('created_at', now()->toDateString())
            ->sum('points');
    }

    public function dailyCap(): int
    {
        return (int) config('points.daily_activity_cap', 1000);
    }

    private function applyToProfile(UserPublic $user, int $points): void
    {
        /** @var UserPublicProfile|null $profile */
        $profile = UserPublicProfile::where('user_public_id', $user->id)
            ->lockForUpdate()
            ->first();

        if (!$profile) {
            throw new \RuntimeException('Profil pengguna tidak ditemukan', 404);
        }

        $profile->increment('total_points', $points);
        $profile->increment('lifetime_points', $points);
    }

    /**
     * Lot earn aktif yang belum kedaluwarsa, urut FIFO (kedaluwarsa terdekat).
     *
     * @return \Illuminate\Support\Collection<int, PointTransaction>
     */
    private function availableLots(UserPublic $user, ?int $excludeId = null)
    {
        return PointTransaction::query()
            ->where('user_public_id', $user->id)
            ->where('type', 'earn')
            ->where('status', 'active')
            ->where('remaining_points', '>', 0)
            ->when($excludeId, fn ($query) => $query->where('id', '!=', $excludeId))
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expires_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function evaluateLevel(UserPublic $user): void
    {
        try {
            app(LoyaltyLevelService::class)->evaluate($user);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengevaluasi level setelah mutasi Point', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function result(int $awarded, UserPublic $user, bool $capped, bool $duplicate, ?PointTransaction $transaction): array
    {
        return [
            'awarded' => $awarded,
            'capped' => $capped,
            'duplicate' => $duplicate,
            'transaction_id' => $transaction?->id,
            'balance' => $this->balance($user),
            'daily_used' => $this->dailyUsed($user),
            'daily_cap' => $this->dailyCap(),
        ];
    }

    /**
     * Transaksi/aktivitas pertama teman yang mendaftar dengan kode referral
     * mengkualifikasi bonus referral akun baru.
     */
    private function qualifyReferralActivity(UserPublic $user, string $ruleKey): void
    {
        if (in_array($ruleKey, [
            self::RULE_CHECKIN,
            self::RULE_PROFILE_COMPLETE,
            self::RULE_WEEKLY_MISSION,
            self::RULE_IDENTITY_VERIFIED,
            self::RULE_REFERRAL_SIGNUP,
            self::RULE_REFERRAL_STU,
        ], true)) {
            return;
        }

        try {
            app(\App\Services\Referral\ReferralService::class)->qualifyAccount($user->fresh());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Kualifikasi referral gagal', [
                'user_public_id' => $user->id,
                'rule_key' => $ruleKey,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function fallbackKey(string $ruleKey, UserPublic $user): string
    {
        return $ruleKey . ':' . $user->id . ':' . Str::uuid();
    }

    private function activityType(string $ruleKey): string
    {
        return match ($ruleKey) {
            self::RULE_CHECKIN => 'Check-in',
            self::RULE_QR_SCAN => 'QR Scan',
            self::RULE_EVENT_CHECKIN => 'Hadir Event',
            self::RULE_SERVICE_ONTIME => 'Servis',
            self::RULE_PROFILE_COMPLETE => 'Profil',
            self::RULE_WEEKLY_MISSION => 'Misi',
            self::RULE_RECEIPT_TRANSACTION => 'Belanja',
            self::RULE_IDENTITY_VERIFIED => 'Verifikasi',
            self::RULE_REFERRAL_SIGNUP => 'Referral',
            self::RULE_REFERRAL_STU => 'Referral',
            default => 'Point',
        };
    }

    private function title(string $ruleKey): string
    {
        return match ($ruleKey) {
            self::RULE_CHECKIN => 'Check-in harian',
            self::RULE_QR_SCAN => 'Scan QR merchant',
            self::RULE_EVENT_CHECKIN => 'Hadir event',
            self::RULE_SERVICE_ONTIME => 'Servis tepat waktu',
            self::RULE_PROFILE_COMPLETE => 'Lengkapi profil + tambah motor',
            self::RULE_WEEKLY_MISSION => 'Misi mingguan',
            self::RULE_RECEIPT_TRANSACTION => 'Belanja di merchant',
            self::RULE_IDENTITY_VERIFIED => 'Verifikasi identitas',
            self::RULE_REFERRAL_SIGNUP => 'Ajak teman bergabung',
            self::RULE_REFERRAL_STU => 'Referral beli motor (STU)',
            default => 'Point masuk',
        };
    }
}
