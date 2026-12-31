<?php

namespace App\Services\Loyalty;

use App\Models\DailyDeal;
use App\Models\DailyDealRedemption;
use App\Models\DailyDealSetting;
use App\Models\UserPublic;
use App\Services\PointService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Deal Hari Ini.
 *
 * - Entry deal dipilih acak stabil per hari dari semua deal aktif (semua level
 *   ikut diundi), batas tampil dari daily_deal_settings.display_limit.
 * - Deal level (Silver/Gold/Platinum) tetap tampil ke semua level; konsumen di
 *   bawah level melihatnya terkunci + syarat level & kekurangan Point.
 * - Minimal 1 slot diisi "teaser" level tertinggi yang tersedia (bila limit
 *   >= 2); sisanya acak. Bila merchant yang tersedia cukup banyak, maksimal
 *   1 deal per merchant per hari.
 * - Tukar Point memakai PointService::spend; voucher terpisah dari RewardClaim
 *   dan berlaku sampai 7 hari setelah batas akhir periode deal (23:59:59 WIB).
 *   Poin hangus bila tidak dipakai.
 */
class DailyDealService
{
    /** Masa berlaku voucher setelah batas akhir periode deal (hari). */
    public const VOUCHER_GRACE_DAYS = 7;

    public const DEFAULT_DISPLAY_LIMIT = 3;
    public const MIN_DISPLAY_LIMIT = 1;
    public const MAX_DISPLAY_LIMIT = 20;

    public function __construct(
        private readonly LoyaltyLevelService $levels,
        private readonly PointService $points
    ) {
    }

    public function displayLimit(): int
    {
        $limit = (int) (DailyDealSetting::query()->orderBy('id')->value('display_limit')
            ?? self::DEFAULT_DISPLAY_LIMIT);

        return max(self::MIN_DISPLAY_LIMIT, min(self::MAX_DISPLAY_LIMIT, $limit));
    }

    /** Tandai voucher Deal Hari Ini yang sudah lewat masa berlakunya sebagai kedaluwarsa. */
    public function expireOverdue(): int
    {
        return DailyDealRedemption::query()
            ->where('status', DailyDealRedemption::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => DailyDealRedemption::STATUS_EXPIRED]);
    }

    /**
     * @return array{slug:string|null,name:string,rank:int,points_balance:int,stats:array<string,int>}
     */
    public function userContext(?UserPublic $user): array
    {
        $balance = 0;
        $profile = $user?->profile;
        $stats = ['points_12m' => 0, 'transactions_12m' => 0, 'ontime_services_12m' => 0];

        if ($user) {
            try {
                $evaluated = $this->levels->evaluate($user);
                $slug = (string) ($evaluated['state']->level_slug ?? 'bronze');
                $stats = array_merge($stats, (array) ($evaluated['stats'] ?? []));
            } catch (\Throwable $e) {
                $slug = (string) (\App\Models\UserLoyaltyState::where('user_public_id', $user->id)->value('level_slug') ?: 'bronze');
            }

            try {
                $balance = (int) $this->points->balance($user);
            } catch (\Throwable $e) {
                $balance = (int) ($profile?->total_points ?? 0);
            }

            $tier = $this->levels->tierBySlug($slug);

            return [
                'slug' => $slug,
                'name' => (string) ($tier['name'] ?? ucfirst($slug)),
                'rank' => $this->levels->rank($slug),
                'points_balance' => $balance,
                'stats' => $stats,
            ];
        }

        return [
            'slug' => null,
            'name' => 'Tamu',
            'rank' => -1,
            'points_balance' => 0,
            'stats' => $stats,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dealsFor(?UserPublic $user = null, ?Carbon $date = null): array
    {
        $this->expireOverdue();

        $today = $date ? $date->copy() : now();
        $dateString = $today->toDateString();
        $limit = $this->displayLimit();
        $context = $this->userContext($user);
        $profileId = optional($user?->profile)->id;

        $pool = DailyDeal::query()
            ->with('merchant:id,title')
            ->where('aktif', true)
            ->whereNotNull('point_cost')
            ->where('point_cost', '>', 0)
            ->whereDate('start_date', '<=', $dateString)
            ->whereDate('end_date', '>=', $dateString)
            ->get();

        $selected = $this->selectDaily($pool, $limit, $dateString);

        $dealIds = $selected->pluck('id')->all();
        $todayCounts = $dealIds === [] ? collect() : DailyDealRedemption::query()
            ->whereIn('daily_deal_id', $dealIds)
            ->whereDate('deal_date', $dateString)
            ->selectRaw('daily_deal_id, COUNT(*) as total')
            ->groupBy('daily_deal_id')
            ->pluck('total', 'daily_deal_id');

        $myCounts = ($profileId && $dealIds !== []) ? DailyDealRedemption::query()
            ->whereIn('daily_deal_id', $dealIds)
            ->where('user_profile_id', $profileId)
            ->whereDate('deal_date', $dateString)
            ->selectRaw('daily_deal_id, COUNT(*) as total')
            ->groupBy('daily_deal_id')
            ->pluck('total', 'daily_deal_id') : collect();

        $deals = $selected->map(function (DailyDeal $deal) use ($context, $user, $todayCounts, $myCounts) {
            return $this->present($deal, $context, $user, (int) ($todayCounts[$deal->id] ?? 0), (int) ($myCounts[$deal->id] ?? 0));
        })->values()->all();

        // Yang bisa ditukar lebih dulu, deal terkunci di belakang (urutan stabil).
        usort($deals, function (array $a, array $b) {
            $lock = ((int) $a['locked']) <=> ((int) $b['locked']);

            return $lock !== 0 ? $lock : ($a['position'] <=> $b['position']);
        });

        foreach ($deals as &$deal) {
            unset($deal['position']);
        }
        unset($deal);

        return [
            'date' => $dateString,
            'display_limit' => $limit,
            'has_silver_access' => ($context['rank'] ?? -1) >= $this->levels->rank('silver'),
            'user_level' => [
                'slug' => $context['slug'],
                'name' => $context['name'],
                'rank' => $context['rank'],
            ],
            'points_balance' => $context['points_balance'],
            'deals' => $deals,
        ];
    }

    /**
     * Pilih deal harian deterministik: 1 teaser level tertinggi + sisanya acak,
     * dengan maksimal 1 deal per merchant bila variasi merchant mencukupi.
     */
    private function selectDaily($pool, int $limit, string $dateString)
    {
        if ($pool->isEmpty() || $limit <= 0) {
            return collect();
        }

        $sortByHash = function ($items) use ($dateString) {
            return $items->sort(function (DailyDeal $a, DailyDeal $b) use ($dateString) {
                $hashA = hash('crc32b', $dateString . ':' . $a->id);
                $hashB = hash('crc32b', $dateString . ':' . $b->id);

                return $hashA === $hashB ? ($a->id <=> $b->id) : strcmp($hashA, $hashB);
            })->values();
        };

        $selected = collect();

        // 1) Teaser level tertinggi yang tersedia.
        $withLevel = $pool->filter(fn (DailyDeal $deal) => ! empty($deal->min_level));
        if ($limit >= 2 && $withLevel->isNotEmpty()) {
            $maxRank = $withLevel->max(fn (DailyDeal $deal) => $this->levels->rank($deal->min_level));
            $teasers = $sortByHash($withLevel->filter(
                fn (DailyDeal $deal) => $this->levels->rank($deal->min_level) === $maxRank
            ));

            if ($teasers->isNotEmpty()) {
                $selected->push($teasers->first());
            }
        }

        $distinctMerchants = $pool->pluck('merchant_id')->filter()->unique()->count();
        $capPerMerchant = $distinctMerchants >= $limit ? 1 : null;

        $rest = $sortByHash($pool->reject(fn (DailyDeal $deal) => $selected->contains('id', $deal->id)));

        foreach ($rest as $deal) {
            if ($selected->count() >= $limit) {
                break;
            }

            if ($capPerMerchant && $deal->merchant_id) {
                $sameMerchant = $selected->filter(
                    fn (DailyDeal $picked) => (int) $picked->merchant_id === (int) $deal->merchant_id
                )->count();

                if ($sameMerchant >= $capPerMerchant) {
                    continue;
                }
            }

            $selected->push($deal);
        }

        // Bila slot belum penuh (mis. semua entry satu merchant), isi tanpa batas merchant.
        if ($selected->count() < $limit) {
            foreach ($rest as $deal) {
                if ($selected->count() >= $limit) {
                    break;
                }

                if (! $selected->contains('id', $deal->id)) {
                    $selected->push($deal);
                }
            }
        }

        return $selected->values();
    }

    /**
     * @param  array{slug:string|null,name:string,rank:int,points_balance:int,stats:array<string,int>}  $context
     * @return array<string, mixed>
     */
    private function present(DailyDeal $deal, array $context, ?UserPublic $user, int $todayCount, int $myCount): array
    {
        $minLevel = $deal->min_level ?: null;
        $requiredRank = $minLevel ? $this->levels->rank($minLevel) : null;
        $levelOk = ! $minLevel || ($user && $context['rank'] >= $requiredRank);
        $locked = (bool) $minLevel && (! $user || $context['rank'] < $requiredRank);

        $pointCost = (int) $deal->point_cost;
        $balance = (int) $context['points_balance'];
        $shortfall = $user ? max(0, $pointCost - $balance) : null;

        $quotaLeft = $deal->daily_quota !== null
            ? max(0, (int) $deal->daily_quota - $todayCount)
            : null;
        $limitReached = $user && $myCount >= max(1, (int) $deal->max_per_user_per_day);

        $blockReason = null;
        $blockMessage = null;

        if (! $user) {
            $blockReason = 'login';
            $blockMessage = 'Masuk untuk menukar deal ini.';
        } elseif (! $levelOk) {
            $blockReason = 'level';
            $blockMessage = 'Deal ini ' . ($deal->min_level_label ?? 'khusus level tertentu');
        } elseif ($quotaLeft !== null && $quotaLeft <= 0) {
            $blockReason = 'quota';
            $blockMessage = 'Kuota deal hari ini sudah habis.';
        } elseif ($limitReached) {
            $blockReason = 'limit';
            $blockMessage = 'Kamu sudah menukar deal ini hari ini.';
        } elseif ($shortfall !== null && $shortfall > 0) {
            $blockReason = 'points';
            $blockMessage = 'Poin kurang ' . number_format($shortfall, 0, ',', '.') . ' Point.';
        }

        $levelRequirement = null;
        $pointsToLevel = null;

        if ($minLevel) {
            $tier = $this->levels->tierBySlug($minLevel);
            $needs = [];
            $minPoints = (int) ($tier['min_points'] ?? 0);
            if ($minPoints > 0) {
                $needs[] = number_format($minPoints, 0, ',', '.') . ' poin dalam 12 bulan';
            }
            if ((int) ($tier['min_transactions'] ?? 0) > 0) {
                $needs[] = (int) $tier['min_transactions'] . ' transaksi tervalidasi';
            }
            if ((int) ($tier['min_ontime_services'] ?? 0) > 0) {
                $needs[] = (int) $tier['min_ontime_services'] . ' servis tepat waktu';
            }
            $levelRequirement = 'Butuh ' . ($tier['name'] ?? ucfirst($minLevel))
                . ($needs ? ': ' . implode(' & ', $needs) : '') . '.';

            if ($user && ! $levelOk && $minPoints > 0) {
                $pointsToLevel = max(0, $minPoints - (int) ($context['stats']['points_12m'] ?? 0));
            }
        }

        return [
            'id' => (int) $deal->id,
            'title' => (string) $deal->title,
            'description' => $deal->description,
            'discount_text' => $deal->discount_text,
            'terms' => $deal->terms,
            'image_url' => $deal->image ? asset($deal->image) : null,
            'audience' => $minLevel ? 'khusus_' . $minLevel : 'umum',
            'merchant' => $deal->merchant ? [
                'id' => (int) $deal->merchant->id,
                'title' => (string) $deal->merchant->title,
            ] : null,
            'period' => [
                'start_date' => optional($deal->start_date)->toDateString(),
                'end_date' => optional($deal->end_date)->toDateString(),
            ],
            'voucher_valid_days' => self::VOUCHER_GRACE_DAYS,
            'voucher_valid_until' => $deal->end_date
                ? $deal->end_date->copy()->addDays(self::VOUCHER_GRACE_DAYS)->endOfDay()->toIso8601String()
                : null,
            'point_cost' => $pointCost,
            'min_level' => $minLevel,
            'min_level_label' => $deal->min_level_label,
            'locked' => $locked,
            'lock_reason' => $minLevel ? 'Khusus ' . ($deal->min_level_label ?? 'level tertentu') : null,
            'level_requirement' => $levelRequirement,
            'points_to_level' => $pointsToLevel,
            'daily_quota' => $deal->daily_quota !== null ? (int) $deal->daily_quota : null,
            'quota_left' => $quotaLeft,
            'max_per_user_per_day' => max(1, (int) $deal->max_per_user_per_day),
            'my_redeemed_today' => $myCount,
            'points_shortfall' => $shortfall,
            'can_redeem' => $blockReason === null,
            'redeem_block_reason' => $blockReason,
            'redeem_block_message' => $blockMessage,
            'position' => 0,
        ];
    }

    /**
     * Tukar Point dengan Deal Hari Ini.
     *
     * @return array<string, mixed>
     * @throws RuntimeException
     */
    public function redeem(UserPublic $user, int $dealId): array
    {
        $this->expireOverdue();

        $profile = $user->profile;

        if (! $profile) {
            throw new RuntimeException('Profil pengguna tidak ditemukan.', 404);
        }

        $context = $this->userContext($user);
        $today = now();

        $result = DB::transaction(function () use ($user, $profile, $context, $dealId, $today) {
            /** @var DailyDeal|null $deal */
            $deal = DailyDeal::with('merchant')->whereKey($dealId)->lockForUpdate()->first();

            if (! $deal || ! $deal->aktif) {
                throw new RuntimeException('Deal tidak ditemukan atau sudah tidak aktif.', 404);
            }

            $todayString = $today->toDateString();

            if (optional($deal->start_date)->toDateString() > $todayString
                || optional($deal->end_date)->toDateString() < $todayString) {
                throw new RuntimeException('Deal ini tidak berlaku hari ini.', 422);
            }

            $pointCost = (int) $deal->point_cost;

            if ($pointCost <= 0) {
                throw new RuntimeException('Deal ini belum memiliki harga Point.', 422);
            }

            if ($deal->min_level) {
                $requiredRank = $this->levels->rank($deal->min_level);

                if ((int) $context['rank'] < $requiredRank) {
                    throw new RuntimeException(
                        'Deal ini ' . ($deal->min_level_label ?? 'khusus level tertentu') . '.',
                        403
                    );
                }
            }

            if ($deal->daily_quota !== null) {
                $usedToday = DailyDealRedemption::query()
                    ->where('daily_deal_id', $deal->id)
                    ->whereDate('deal_date', $todayString)
                    ->count();

                if ($usedToday >= (int) $deal->daily_quota) {
                    throw new RuntimeException('Kuota deal hari ini sudah habis.', 422);
                }
            }

            $myToday = DailyDealRedemption::query()
                ->where('daily_deal_id', $deal->id)
                ->where('user_profile_id', $profile->id)
                ->whereDate('deal_date', $todayString)
                ->count();

            if ($myToday >= max(1, (int) $deal->max_per_user_per_day)) {
                throw new RuntimeException('Kamu sudah menukar deal ini hari ini.', 422);
            }

            $balance = (int) $this->points->balance($user);

            if ($balance < $pointCost) {
                $shortfall = $pointCost - $balance;

                throw new RuntimeException(
                    'Poin tidak cukup. Butuh ' . number_format($pointCost, 0, ',', '.')
                        . ' Point, saldo kamu ' . number_format($balance, 0, ',', '.')
                        . ' (kurang ' . number_format($shortfall, 0, ',', '.') . ' Point).',
                    422
                );
            }

            do {
                $code = 'DLY-' . strtoupper(Str::random(8));
            } while (DailyDealRedemption::where('kode_voucher', $code)->exists());

            // Voucher berlaku sampai 7 hari setelah batas akhir periode deal, 23:59:59 WIB.
            $expiresAt = ($deal->end_date ? $deal->end_date->copy() : $today->copy())
                ->addDays(self::VOUCHER_GRACE_DAYS)
                ->endOfDay();

            $redemption = DailyDealRedemption::create([
                'daily_deal_id' => $deal->id,
                'user_profile_id' => $profile->id,
                'user_public_id' => $user->id,
                'deal_date' => $todayString,
                'kode_voucher' => $code,
                'status' => DailyDealRedemption::STATUS_ACTIVE,
                'point_used' => $pointCost,
                'expires_at' => $expiresAt,
                'source' => 'daily_deal',
            ]);

            $spend = $this->points->spend($user, $pointCost, [
                'source' => $redemption,
                'merchant_id' => $deal->merchant_id,
                'idempotency_key' => 'daily_deal:' . $redemption->id,
                'title' => 'Tukar ' . $deal->title,
                'note' => 'Tukar Point Deal Hari Ini ' . $deal->title,
            ]);

            $redemption->update(['point_transaction_id' => $spend['transaction_id']]);

            return [
                'id' => (string) $redemption->id,
                'redemption_id' => (string) $redemption->id,
                'deal_id' => (int) $deal->id,
                'title' => (string) $deal->title,
                'merchant_name' => $deal->merchant?->title,
                'kode_voucher' => $redemption->kode_voucher,
                'status' => $redemption->status,
                'deal_date' => $redemption->deal_date?->toDateString(),
                'expires_at' => $redemption->expires_at?->toIso8601String(),
                'points_spent' => $pointCost,
                'points_balance' => $spend['balance'],
            ];
        });

        $validUntil = DailyDealRedemption::find($result['redemption_id'])?->expires_at;
        $validUntilText = $validUntil ? $validUntil->format('d/m/Y H:i') . ' WIB' : '7 hari setelah akhir periode';

        return [
            'message' => 'Deal berhasil ditukar. Voucher berlaku sampai ' . $validUntilText . '; Poin hangus bila tidak dipakai.',
            'redemption' => $result,
        ];
    }
}
