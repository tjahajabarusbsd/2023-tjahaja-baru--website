<?php

namespace App\Services;

use App\Models\AccessoryOrder;
use App\Models\ApparelOrder;
use App\Models\BookingService;
use App\Models\PointTransaction;
use App\Models\QrScanLog;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Models\UserPublic;
use Carbon\Carbon;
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
     * Dasar perhitungan level sesuai PRD §11. Pembatalan (adjustment negatif)
     * mengurangi hitungan; redeem dan expire tidak mengurangi.
     */
    public static function earnedLast12Months(UserPublic $user, ?Carbon $since = null): int
    {
        $since = $since ?: now()->subMonths(12);

        $sum = (int) PointTransaction::where('user_public_id', $user->id)
            ->whereIn('type', ['earn', 'adjustment'])
            ->whereIn('status', ['active', 'pending'])
            ->where('created_at', '>=', $since)
            ->sum('points');

        return max(0, $sum);
    }

    /**
     * Rincian transaksi terverifikasi 12 bulan terakhir.
     * Sumber diatur di config('loyalty.verified_transaction_sources') agar
     * sumber baru (mis. ulasan kuliner) bisa ditambahkan tanpa mengubah aturan.
     *
     * @return array{qr_merchant:int, store_order:int, receipt_transaction:int, total:int}
     */
    public static function verifiedTransactionsBreakdown(UserPublic $user, ?Carbon $since = null): array
    {
        $since = $since ?: now()->subMonths(12);
        $sources = (array) config('loyalty.verified_transaction_sources', [
            'qr_merchant' => false,
            'store_order' => true,
            'receipt_transaction' => true,
        ]);

        $qr = 0;
        if (! empty($sources['qr_merchant'])) {
            $qr = QrScanLog::query()
                ->where('user_public_id', $user->id)
                ->where('scanned_at', '>=', $since)
                ->whereHas('qrcode.promo.merchant', function ($query) {
                    $query->where('is_internal', true);
                })
                ->count();
        }

        $storeOrders = 0;
        if (! empty($sources['store_order'])) {
            $minTotal = (int) config('loyalty.store_order_min_verified', 50000);

            $storeOrders = AccessoryOrder::query()
                ->where('user_public_id', $user->id)
                ->where('status', 'completed')
                ->whereNotNull('completed_at')
                ->where('completed_at', '>=', $since)
                ->where('total_price', '>=', $minTotal)
                ->count()
                + ApparelOrder::query()
                    ->where('user_public_id', $user->id)
                    ->where('status', 'completed')
                    ->whereNotNull('completed_at')
                    ->where('completed_at', '>=', $since)
                    ->where('total_price', '>=', $minTotal)
                    ->count();
        }

        $receipts = 0;
        if (! empty($sources['receipt_transaction'])) {
            $minReceipt = (int) config('loyalty.receipt_min_verified', 50000);

            $receipts = \App\Models\ReceiptTransaction::query()
                ->where('user_public_id', $user->id)
                ->where('status', \App\Models\ReceiptTransaction::STATUS_CONFIRMED)
                ->whereNotNull('confirmed_at')
                ->where('confirmed_at', '>=', $since)
                ->where('total_belanja', '>=', $minReceipt)
                // Hanya belanja di merchant grup (is_internal = true) yang
                // dihitung sebagai transaksi terverifikasi syarat level.
                ->whereHas('merchant', function ($query) {
                    $query->where('is_internal', true);
                })
                ->count();
        }

        return [
            'qr_merchant' => $qr,
            'store_order' => $storeOrders,
            'receipt_transaction' => $receipts,
            'total' => $qr + $storeOrders + $receipts,
        ];
    }

    public static function verifiedTransactionsLast12Months(UserPublic $user, ?Carbon $since = null): int
    {
        return (int) self::verifiedTransactionsBreakdown($user, $since)['total'];
    }

    /**
     * Servis tepat waktu di dealer dalam 12 bulan terakhir: booking dealer
     * berstatus selesai dan tanggal selesai tidak melewati tanggal booking.
     */
    public static function ontimeServicesLast12Months(UserPublic $user, ?Carbon $since = null): int
    {
        $since = $since ?: now()->subMonths(12);

        return BookingService::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['done', 'completed'])
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $since)
            ->where(function ($query) {
                $query->where('type', 'dealer')->orWhereNull('type');
            })
            ->whereRaw('DATE(completed_at) <= DATE(tanggal)')
            ->count();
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
