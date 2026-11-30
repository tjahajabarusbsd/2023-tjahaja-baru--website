<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\BookingService;
use App\Models\QrScanLog;
use App\Services\LoyaltyService;
use Illuminate\Support\Facades\Auth;

class LoyaltyTierController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $since = now()->subMonths(12);

        // Level memakai Point yang DIDAPAT 12 bulan terakhir, bukan saldo.
        $earned = LoyaltyService::earnedLast12Months($user);

        $transactions = QrScanLog::where('user_public_id', $user->id)
            ->where('scanned_at', '>=', $since)
            ->count();

        $services = BookingService::where('user_id', $user->id)
            ->whereIn('status', ['completed', 'done'])
            ->where('tanggal', '>=', $since->toDateString())
            ->count();

        $tiers = config('loyalty.tiers');
        $currentTier = $tiers[0];

        foreach (array_reverse($tiers) as $tier) {
            if (
                $earned >= $tier['min_points']
                && $transactions >= ($tier['min_transactions'] ?? 0)
                && $services >= ($tier['min_ontime_services'] ?? 0)
            ) {
                $currentTier = $tier;
                break;
            }
        }

        if (isset($currentTier['max_points']) && $currentTier['max_points'] !== null) {
            $progress = ($earned - $currentTier['min_points']) /
                ($currentTier['max_points'] - $currentTier['min_points']);
            $progress = max(0, min(1, round($progress, 2)));
        } else {
            $progress = 1;
        }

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
                'current_tier' => [
                    'name' => $currentTier['name'],
                    'slug' => $currentTier['slug'] ?? strtolower($currentTier['name']),
                    'min_points' => $currentTier['min_points'],
                    'max_points' => $currentTier['max_points'] ?? null,
                    'progress' => $progress,
                    'color' => $currentTier['color'],
                    'benefits' => $benefitsOf($currentTier),
                ],
                'tiers' => array_map(function ($tier) use ($benefitsOf) {
                    return [
                        'name' => $tier['name'],
                        'slug' => $tier['slug'] ?? strtolower($tier['name']),
                        'min_points' => $tier['min_points'],
                        'max_points' => $tier['max_points'] ?? null,
                        'color' => $tier['color'],
                        'benefits' => $benefitsOf($tier),
                    ];
                }, $tiers),
            ],
        ];

        return response()->json($response, 200);
    }
}
