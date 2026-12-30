<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReceiptRequest;
use App\Models\ReceiptTransaction;
use App\Services\Receipt\ReceiptTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MerchantReceiptController extends Controller
{
    public function __construct(private readonly ReceiptTransactionService $receipts)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $merchant = $request->user()->merchant;
        $this->receipts->expireDueForMerchant($merchant);

        $items = ReceiptTransaction::with(['consumer'])
            ->where('merchant_id', $merchant->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (ReceiptTransaction $receipt) => $this->receipts->formatForMerchant($receipt))
            ->values()
            ->all();

        return ApiResponse::success('Daftar struk berhasil diambil', [
            'items' => $items,
            'limit' => [
                'daily_limit' => ReceiptTransactionService::DAILY_LIMIT,
                'daily_used' => $this->receipts->dailyUsed($merchant),
                'min_total' => ReceiptTransactionService::MIN_TOTAL,
                'max_total' => ReceiptTransactionService::MAX_TOTAL,
                'points_per_rupiah' => ReceiptTransactionService::POINTS_PER_RUPIAH,
                'qr_ttl_minutes' => ReceiptTransactionService::QR_TTL_MINUTES,
            ],
        ]);
    }

    public function store(StoreReceiptRequest $request): JsonResponse
    {
        $merchant = $request->user()->merchant;
        $data = $request->validated();

        try {
            $receipt = $this->receipts->createQr(
                $merchant,
                $request->user(),
                (int) $data['total_belanja'],
                $data['kode_struk'] ?? null,
                $request->boolean('tanpa_nomor_struk')
            );
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        }

        return ApiResponse::success('QR struk berhasil dibuat', [
            'receipt' => $this->receipts->formatForMerchant($receipt),
            'limit' => [
                'daily_limit' => ReceiptTransactionService::DAILY_LIMIT,
                'daily_used' => $this->receipts->dailyUsed($merchant),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $merchant = $request->user()->merchant;
        $this->receipts->expireDueForMerchant($merchant);

        $receipt = ReceiptTransaction::with(['consumer'])
            ->where('merchant_id', $merchant->id)
            ->find($id);

        if (! $receipt) {
            return ApiResponse::error('Struk tidak ditemukan.', 404);
        }

        return ApiResponse::success('Status struk berhasil diambil', [
            'receipt' => $this->receipts->formatForMerchant($receipt),
        ]);
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        try {
            $receipt = $this->receipts->confirm($request->user()->merchant, $id, $request->user());
        } catch (\RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 400);
        }

        return ApiResponse::success('Transaksi selesai. Point konsumen sudah aktif.', [
            'receipt' => $this->receipts->formatForMerchant($receipt),
        ]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $receipt = $this->receipts->cancel(
                $request->user()->merchant,
                $id,
                $request->user(),
                $validated['reason'] ?? null
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 400);
        }

        return ApiResponse::success('Transaksi struk dibatalkan.', [
            'receipt' => $this->receipts->formatForMerchant($receipt),
        ]);
    }
}
