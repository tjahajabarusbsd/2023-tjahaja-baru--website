<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Receipt\ReceiptReportService;
use App\Services\Receipt\ReceiptTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class MerchantReportController extends Controller
{
    public function __construct(
        private readonly ReceiptReportService $reports,
        private readonly ReceiptTransactionService $receipts
    ) {
    }

    /** GET /merchant/reports/daily?date=YYYY-MM-DD */
    public function daily(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $merchant = $request->user()->merchant;
        $date = $data['date'] ?? now()->toDateString();

        $this->receipts->expireDueForMerchant($merchant);

        return ApiResponse::success('Laporan harian berhasil diambil', $this->reports->daily($merchant, $date));
    }

    /** POST /merchant/reports/daily/close */
    public function close(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $merchant = $request->user()->merchant;
        $this->receipts->expireDueForMerchant($merchant);

        try {
            $closure = $this->reports->close(
                $merchant,
                $request->user(),
                $data['date'],
                $data['note'] ?? null
            );
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        }

        return ApiResponse::success('Laporan hari ini sudah ditandai sudah dicek.', [
            'date' => $data['date'],
            'closure' => $closure,
            'summary' => $this->reports->daily($merchant, $data['date'])['summary'],
        ]);
    }

    /** GET /merchant/reports/daily/export?date=YYYY-MM-DD */
    public function export(Request $request): Response
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $merchant = $request->user()->merchant;
        $date = $data['date'] ?? now()->toDateString();
        $this->receipts->expireDueForMerchant($merchant);

        $csv = $this->reports->csv($merchant, $date);
        $slug = preg_replace('/[^A-Za-z0-9]+/', '-', (string) $merchant->title) ?: 'merchant';
        $filename = 'laporan-kasir-' . trim($slug, '-') . '-' . $date . '.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
