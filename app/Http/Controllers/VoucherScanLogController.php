<?php

namespace App\Http\Controllers;

use App\Models\VoucherScanLog;
use App\Services\VoucherRedemptionService;
use Illuminate\Http\Request;
use App\Helpers\ApiResponse;

class VoucherScanLogController extends Controller
{
    public function index(Request $request)
    {
        $merchantId = $request->user()->merchant_id;

        // Ambil query builder
        $query = VoucherScanLog::with(['rewardClaim.reward'])
            ->where('scanned_by_merchant_id', $merchantId)
            ->where('scan_mode', VoucherRedemptionService::MODE_CASHIER);

        // === Filter bulan ===
        if ($request->has('month') && is_numeric($request->month)) {
            $query->whereMonth('scan_time', $request->month);
        }

        // === Filter tahun ===
        if ($request->has('year') && is_numeric($request->year)) {
            $query->whereYear('scan_time', $request->year);
        }

        // Urutkan terbaru
        $logs = $query->orderBy('scan_time', 'desc')->get();

        // Mapping data untuk frontend
        $data = $logs->map(function ($log) {
            return [
                'title' => optional(optional($log->rewardClaim)->reward)->title ?? '-',

                'date_time' => $log->scan_time
                    ? $log->scan_time->format('d M Y H:i')
                    : null,

                'status' => match ($log->result_status) {
                    'valid' => 'Valid',
                    'expired' => 'Kadaluarsa',
                    'invalid_merchant' => 'Merchant tidak sesuai',
                    default => 'Tidak Valid'
                }
            ];
        });

        return ApiResponse::success(
            'Riwayat scan berhasil diambil',
            $data
        );
    }

    public function store(Request $request, VoucherRedemptionService $service)
    {
        $request->validate([
            'kode_voucher' => 'required|string',
        ]);

        $merchant = $request->user()->merchant;

        if (!$merchant) {
            return ApiResponse::error('Akun ini tidak terhubung ke merchant', 403);
        }

        $result = $service->redeem(
            (string) $request->kode_voucher,
            VoucherRedemptionService::MODE_CASHIER,
            $merchant
        );

        $message = $result['message'];
        unset($result['message']);

        return ApiResponse::success($message, $result);
    }
}
