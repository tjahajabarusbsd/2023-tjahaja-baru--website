<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\FeatureStatus;
use App\Models\Qrcode;
use App\Models\RewardClaim;
use App\Services\Event\EventCheckinService;
use App\Services\VoucherRedemptionService;
use Illuminate\Http\Request;

class ConsumerScanController extends Controller
{
    /**
     * Satu pintu scan konsumen: QR event (prefix EVT-), QR promo/tautan
     * (tabel qrcodes), atau kode voucher milik sendiri (reward_claims).
     * Jenis kode dikenali di server sehingga PWA tidak butuh tab mode.
     */
    public function resolve(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:200',
        ]);

        $code = trim($validated['code']);
        $user = $request->user();

        // QR Code Struk dari portal merchant (prefix STRUK-): kasir buat QR,
        // konsumen scan, Point berstatus tertunda sampai kasir konfirmasi.
        if (\App\Services\Receipt\ReceiptTransactionService::isReceiptToken($code)) {
            try {
                $result = app(\App\Services\Receipt\ReceiptTransactionService::class)->scan($user, $code);

                return ApiResponse::success($result['message'], $result);
            } catch (\RuntimeException $e) {
                return ApiResponse::error($e->getMessage(), $e->getCode() ?: 400, ['type' => 'receipt']);
            }
        }

        // QR check-in acara klub (prefix CLUB-).
        if (\App\Models\ClubActivity::isClubCheckinCode($code)) {
            try {
                $result = app(\App\Services\Community\ClubActivityService::class)->checkin($user, $code);

                return ApiResponse::success($result['message'], $result);
            } catch (\RuntimeException $e) {
                return ApiResponse::error($e->getMessage(), $e->getCode() ?: 400, ['type' => 'club_checkin']);
            }
        }

        $isEvent = EventCheckinService::isEventCode($code);
        $isPromo = ! $isEvent && Qrcode::where('kode', $code)->exists();

        if ($isEvent || $isPromo) {
            $status = FeatureStatus::where('key', 'qr_scan')->first();

            if ($status && ! $status->is_active) {
                return ApiResponse::error(
                    $status->maintenance_message ?? 'Fitur sedang maintenance',
                    503,
                    [
                        'error_code' => 'FEATURE_MAINTENANCE',
                        'feature'    => $status->key,
                        'until'      => $status->maintenance_until?->toIso8601String(),
                    ]
                );
            }

            return app(QrScanController::class)->processQr($code, 'scan');
        }

        if (RewardClaim::where('kode_voucher', $code)->exists()) {
            if (! config('points.voucher_self_redeem_enabled')) {
                return ApiResponse::error('Voucher hanya bisa ditukar oleh kasir merchant', 403);
            }

            $result = app(VoucherRedemptionService::class)->redeem(
                $code,
                VoucherRedemptionService::MODE_CONSUMER_SELF,
                null,
                $user
            );

            $result['type'] = 'voucher';

            return ApiResponse::success($result['message'], $result);
        }

        return ApiResponse::error(
            'QR atau kode tidak dikenali. Periksa kembali kode yang dipindai.',
            404
        );
    }
}
