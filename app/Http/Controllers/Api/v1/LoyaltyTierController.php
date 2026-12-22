<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Services\Loyalty\LoyaltyLevelService;
use Illuminate\Support\Facades\Auth;

class LoyaltyTierController extends Controller
{
    public function __construct(private readonly LoyaltyLevelService $levels)
    {
    }

    public function index()
    {
        $user = Auth::user();

        // Evaluasi state: buat state bila belum ada dan naikkan level bila
        // syarat level lebih tinggi sudah terpenuhi (PRD §11).
        $evaluated = $this->levels->evaluate($user);
        $state = $evaluated['state'];
        $stats = $evaluated['stats'];
        $tiers = $this->levels->tiers();
        $currentTier = $this->levels->tierBySlug($state->level_slug);

        $earned = (int) $stats['points_12m'];
        $transactions = (int) $stats['transactions_12m'];
        $services = (int) $stats['ontime_services_12m'];

        if (isset($currentTier['max_points']) && $currentTier['max_points'] !== null) {
            $progress = ($earned - $currentTier['min_points']) /
                ($currentTier['max_points'] - $currentTier['min_points']);
            $progress = max(0, min(1, round($progress, 2)));
        } else {
            $progress = 1;
        }

        $currentRank = $this->levels->rank($currentTier['slug']);
        $nextTier = $tiers[$currentRank + 1] ?? null;

        $benefitsOf = function (array $tier): array {
            return $tier['benefits'] ?? [
                $tier['voucher_service'] . ' voucher servis',
            ];
        };

        $response = [
            'status' => 'success',
            'code' => 200,
            'message' => 'Data loyalty tier berhasil diambil',
            'data' => [
                'current_points' => $earned,
                'total_points' => (int) (optional($user->profile)->total_points ?? 0),
                'life_time_points' => (int) (optional($user->profile)->lifetime_points ?? 0),
                'points_earned_12m' => $earned,
                'transactions_12m' => $transactions,
                'ontime_services_12m' => $services,
                'transactions_breakdown' => $stats['breakdown'],
                'achieved_at' => optional($state->achieved_at)->toDateString(),
                'review_at' => optional($state->review_at)->toDateString(),
                'current_tier' => [
                    'name' => $currentTier['name'],
                    'slug' => $currentTier['slug'] ?? strtolower($currentTier['name']),
                    'min_points' => $currentTier['min_points'],
                    'max_points' => $currentTier['max_points'] ?? null,
                    'min_transactions' => (int) ($currentTier['min_transactions'] ?? 0),
                    'min_ontime_services' => (int) ($currentTier['min_ontime_services'] ?? 0),
                    'shop_multiplier' => (float) ($currentTier['shop_multiplier'] ?? 1),
                    'progress' => $progress,
                    'color' => $currentTier['color'],
                    'achieved_at' => optional($state->achieved_at)->toDateString(),
                    'review_at' => optional($state->review_at)->toDateString(),
                    'benefits' => $benefitsOf($currentTier),
                ],
                'next_tier' => $nextTier ? [
                    'name' => $nextTier['name'],
                    'slug' => $nextTier['slug'] ?? strtolower($nextTier['name']),
                    'min_points' => (int) $nextTier['min_points'],
                    'min_transactions' => (int) ($nextTier['min_transactions'] ?? 0),
                    'min_ontime_services' => (int) ($nextTier['min_ontime_services'] ?? 0),
                    'shortages' => $this->levels->shortages($nextTier, $stats),
                ] : null,
                'tiers' => array_map(function ($tier) use ($benefitsOf) {
                    return [
                        'name' => $tier['name'],
                        'slug' => $tier['slug'] ?? strtolower($tier['name']),
                        'min_points' => $tier['min_points'],
                        'max_points' => $tier['max_points'] ?? null,
                        'min_transactions' => (int) ($tier['min_transactions'] ?? 0),
                        'min_ontime_services' => (int) ($tier['min_ontime_services'] ?? 0),
                        'shop_multiplier' => (float) ($tier['shop_multiplier'] ?? 1),
                        'color' => $tier['color'],
                        'benefits' => $benefitsOf($tier),
                    ];
                }, $tiers),
            ],
        ];

        return response()->json($response, 200);
    }
}
