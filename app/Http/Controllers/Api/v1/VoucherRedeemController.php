<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\VoucherRedemptionService;
use Illuminate\Http\Request;

class VoucherRedeemController extends Controller
{
    /**
     * Penukaran voucher oleh pemilik voucher sendiri. Ini jalur sementara
     * selama belum ada akun kasir; matikan lewat
     * VOUCHER_SELF_REDEEM_ENABLED=false saat akun kasir sudah tersedia.
     */
    public function store(Request $request, VoucherRedemptionService $service)
    {
        if (!config('points.voucher_self_redeem_enabled')) {
            return ApiResponse::error('Scan voucher hanya dapat dilakukan oleh kasir merchant', 403);
        }

        $validated = $request->validate([
            'kode_voucher' => 'required|string|max:50',
        ]);

        $result = $service->redeem(
            $validated['kode_voucher'],
            VoucherRedemptionService::MODE_CONSUMER_SELF,
            null,
            $request->user()
        );

        $message = $result['message'];
        unset($result['message']);

        return ApiResponse::success($message, $result);
    }
}
