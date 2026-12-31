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
        $query = VoucherScanLog::with([
                'rewardClaim.reward',
                'rewardClaim.userProfile.userPublic',
                'dailyDealRedemption.dailyDeal',
                'dailyDealRedemption.userPublic',
            ])
            ->where('scanned_by_merchant_id', $merchantId)
            ->where('scan_mode', VoucherRedemptionService::MODE_CASHIER);

        // === Filter bulan ===
        if ($request->filled('month') && is_numeric($request->month)) {
            $query->whereMonth('scan_time', (int) $request->month);
        }

        // === Filter tahun ===
        if ($request->filled('year') && is_numeric($request->year)) {
            $query->whereYear('scan_time', (int) $request->year);
        }

        if ($request->filled('status')) {
            $query->where('result_status', (string) $request->status);
        }

        // Urutkan terbaru
        $query->orderByDesc('scan_time')->orderByDesc('id');

        $formatLog = function (VoucherScanLog $log) {
            $deal = $log->dailyDealRedemption;
            $title = optional(optional($log->rewardClaim)->reward)->title
                ?: optional(optional($deal)->dailyDeal)->title
                ?: '-';
            $customer = optional(optional(optional($log->rewardClaim)->userProfile)->userPublic)->name
                ?: optional(optional($deal)->userPublic)->name;

            return [
                'id' => (string) $log->id,
                'title' => $title,
                'customer_name' => $customer,
                'date_time' => $log->scan_time
                    ? $log->scan_time->format('d M Y H:i')
                    : null,
                'scan_time' => $log->scan_time?->toIso8601String(),
                'result_status' => $log->result_status,
                'status' => $this->statusLabel($log->result_status),
                'source' => $deal ? 'daily_deal' : 'reward',
                'source_label' => $deal ? 'Deal Hari Ini' : 'Tukar Point',
            ];
        };

        // Paginasi opt-in: tanpa page/per_page bentuk lama (array) tetap dipertahankan.
        if ($request->has('page') || $request->has('per_page')) {
            $perPage = (int) $request->input('per_page', 20);
            $perPage = max(1, min(50, $perPage));

            $paginator = $query->paginate($perPage);

            return ApiResponse::success('Riwayat scan berhasil diambil', [
                'items' => collect($paginator->items())->map($formatLog)->values()->all(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ]);
        }

        $logs = $query->get();

        return ApiResponse::success(
            'Riwayat scan berhasil diambil',
            $logs->map($formatLog)->values()
        );
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'valid' => 'Valid',
            'expired' => 'Kadaluarsa',
            'invalid_merchant' => 'Merchant tidak sesuai',
            'used' => 'Sudah terpakai',
            'inactive' => 'Tidak aktif',
            'not_found' => 'Tidak ditemukan',
            'not_owner' => 'Bukan milik akun',
            default => 'Tidak Valid',
        };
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
