<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Helpers\ApiResponse;
use App\Models\DailyDealRedemption;
use App\Models\RewardClaim;
use App\Services\Loyalty\DailyDealService;

class RewardClaimController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $userProfile = $user->profile;

        app(DailyDealService::class)->expireOverdue();

        $claims = RewardClaim::with('reward.merchant')
            ->where('user_profile_id', $userProfile->id)
            ->latest()
            ->get()
            ->map(function ($claim) {
                return [
                    'id' => (string) $claim->id,
                    'merchantName' => $claim->reward->merchant ? $claim->reward->merchant->title : null,
                    'promo' => $claim->reward->title,
                    'status' => $claim->status_label,
                    'expiredAt' => $claim->expires_at,
                    'kodeVoucher' => $claim->kode_voucher,
                    'logoUrl' => $claim->reward->merchant && $claim->reward->merchant->image
                        ? asset($claim->reward->merchant->image)
                        : null,
                    'source' => 'reward',
                    'sourceLabel' => 'Tukar Point',
                    'isDailyDeal' => false,
                ];
            });

        $dealRedemptions = DailyDealRedemption::with('dailyDeal.merchant')
            ->where('user_profile_id', $userProfile->id)
            ->latest()
            ->get()
            ->map(function (DailyDealRedemption $redemption) {
                $offer = $redemption->dailyDeal;
                $merchant = $offer?->merchant;

                return [
                    'id' => 'dd-' . $redemption->id,
                    'merchantName' => $merchant?->title,
                    'promo' => $offer?->title ?? 'Deal Hari Ini',
                    'status' => $redemption->status_label,
                    'expiredAt' => $redemption->expires_at?->toIso8601String(),
                    'kodeVoucher' => $redemption->kode_voucher,
                    'logoUrl' => $merchant && $merchant->image ? asset($merchant->image) : null,
                    'source' => 'daily_deal',
                    'sourceLabel' => 'Deal Hari Ini',
                    'isDailyDeal' => true,
                    'pointUsed' => (int) $redemption->point_used,
                    'dealDate' => $redemption->deal_date?->toDateString(),
                ];
            });

        $formatted = $claims->concat($dealRedemptions)->values();

        return ApiResponse::success('Daftar reward yang sudah diklaim', $formatted);
    }

    public function show($id)
    {
        $user = auth()->user();
        $userProfile = $user->profile;

        $claim = RewardClaim::with('reward.merchant')
            ->where('user_profile_id', $userProfile->id)
            ->where('id', $id)
            ->first();

        if (!$claim) {
            return ApiResponse::error('Detail hadiah tidak ditemukan', 404);
        }

        $data = [
            'id' => (string) $claim->id,
            'merchantName' => $claim->reward->merchant ? $claim->reward->merchant->title : null,
            'promo' => $claim->reward->title,
            'qrCode' => $claim->kode_voucher,
            'instruction' => 'Lihatkan Kode QR ini ke kasir'
        ];

        return ApiResponse::success('Detail reward claim berhasil diambil', $data);
    }
}