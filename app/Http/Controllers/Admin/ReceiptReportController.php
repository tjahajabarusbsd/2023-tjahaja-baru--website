<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Services\Receipt\ReceiptReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\Response;

/**
 * Laporan QR Code Struk lintas unit untuk admin/keuangan.
 */
class ReceiptReportController extends Controller
{
    public function __construct(private readonly ReceiptReportService $reports)
    {
    }

    public function index(Request $request): View
    {
        [$merchantId, $from, $to] = $this->filters($request);

        $report = $this->reports->adminReport($merchantId, $from, $to);
        $merchants = Merchant::query()->orderBy('title')->pluck('title', 'id')->all();

        return view('admin.receipt_report', compact('report', 'merchants', 'merchantId', 'from', 'to'));
    }

    public function export(Request $request): Response
    {
        [$merchantId, $from, $to] = $this->filters($request);

        $csv = $this->reports->adminCsv($merchantId, $from, $to);
        $filename = 'laporan-qr-struk-' . $from . '-sd-' . $to . '.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @return array{0: ?int, 1: string, 2: string}
     */
    private function filters(Request $request): array
    {
        $today = now()->toDateString();
        $merchantId = $request->filled('merchant_id') ? (int) $request->input('merchant_id') : null;

        $from = $request->input('from');
        $to = $request->input('to');

        $from = $from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : $today;
        $to = $to && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : $today;

        if (Carbon::parse($from)->gt(Carbon::parse($to))) {
            [$from, $to] = [$to, $from];
        }

        // Batasi rentang laporan agar query tetap ringan (maks. 92 hari).
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 92) {
            $from = Carbon::parse($to)->subDays(92)->toDateString();
        }

        return [$merchantId, $from, $to];
    }
}
