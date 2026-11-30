<?php

namespace App\Services;

use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Models\UserPublic;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LoyaltyService
{
    public static function getTierByPoints(int $points): array
    {
        $tiers = config('loyalty.tiers');
        $currentTier = $tiers[0];

        foreach (array_reverse($tiers) as $tier) {
            if ($points >= $tier['min_points']) {
                $currentTier = $tier;
                break;
            }
        }

        $user = Auth::user();

        return [
            'tier' => $currentTier['name'],
            'slug' => $currentTier['slug'] ?? strtolower($currentTier['name']),
            'points' => (int) (optional(optional($user)->profile)->total_points ?? 0),
            'life_time_points' => $points,
            'color' => $currentTier['color'],
            'voucher_service' => $currentTier['voucher_service'],
        ];
    }

    /**
     * Point yang didapat (bukan saldo) dalam 12 bulan terakhir.
     * Dasar perhitungan level sesuai PRD §11.
     */
    public static function earnedLast12Months(UserPublic $user): int
    {
        return (int) PointTransaction::where('user_public_id', $user->id)
            ->where('type', 'earn')
            ->whereIn('status', ['active', 'pending'])
            ->where('created_at', '>=', now()->subMonths(12))
            ->sum('points');
    }

    public static function grantTierBenefits($userProfile, string $tierName): void
    {
        $tiers = config('loyalty.tiers');
        $tier = collect($tiers)->firstWhere('name', $tierName);

        if (!$tier) {
            return;
        }

        $reward = Reward::where('type', 'loyalty')->first();
        if (!$reward) {
            return;
        }

        for ($i = 0; $i < $tier['voucher_service']; $i++) {
            RewardClaim::create([
                'user_profile_id' => $userProfile->id,
                'reward_id' => $reward->id,
                'status' => 'aktif',
                'point_used' => 0,
                'kode_voucher' => Str::upper(Str::random(10)),
                'source' => 'loyalty_' . strtolower($tierName),
                'expires_at' => now()->addMonths((int) config('points.expiry_months', 12)),
            ]);
        }
    }
}
