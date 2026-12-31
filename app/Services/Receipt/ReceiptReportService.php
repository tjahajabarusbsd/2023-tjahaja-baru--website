<?php

namespace App\Services\Receipt;

use App\Models\Merchant;
use App\Models\MerchantDailyClosure;
use App\Models\ReceiptTransaction;
use App\Models\VoucherScanLog;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laporan harian & rekonsiliasi manual (Mode A) QR Code Struk.
 *
 * Angka dihitung dari transaksi struk yang tercatat di panel merchant;
 * pencocokan dengan POS dilakukan manual oleh Kepala Unit/Keuangan melalui
 * daftar transaksi, nomor struk, dan ekspor CSV.
 */
class ReceiptReportService
{
    public function __construct(private readonly ReceiptTransactionService $receipts)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function daily(Merchant $merchant, string $date): array
    {
        [$start, $end] = $this->dayBounds($date);

        $transactions = ReceiptTransaction::with(['consumer', 'cashier', 'rewardClaim.reward', 'dailyDealRedemption.dailyDeal'])
            ->where('merchant_id', $merchant->id)
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $scanned = $transactions->where('status', ReceiptTransaction::STATUS_SCANNED);
        $confirmed = $transactions->where('status', ReceiptTransaction::STATUS_CONFIRMED);
        $waiting = $transactions->where('status', ReceiptTransaction::STATUS_WAITING);
        $cancelled = $transactions->where('status', ReceiptTransaction::STATUS_CANCELLED);
        $expired = $transactions->where('status', ReceiptTransaction::STATUS_EXPIRED);

        $pointsActive = (int) $confirmed->sum('poin');
        $pointsPending = (int) $scanned->sum('poin');

        $autoVouchers = $transactions
            ->filter(fn (ReceiptTransaction $row) => ($row->reward_claim_id || $row->daily_deal_redemption_id)
                && in_array($row->status, [ReceiptTransaction::STATUS_SCANNED, ReceiptTransaction::STATUS_CONFIRMED], true))
            ->map(function (ReceiptTransaction $row) {
                return [
                    'type' => 'auto',
                    'type_label' => $row->daily_deal_redemption_id ? 'Otomatis (Deal Hari Ini)' : 'Otomatis (QR Struk)',
                    'voucher_name' => optional(optional($row->rewardClaim)->reward)->title
                        ?: optional(optional($row->dailyDealRedemption)->dailyDeal)->title,
                    'voucher_code' => optional($row->rewardClaim)->kode_voucher
                        ?: optional($row->dailyDealRedemption)->kode_voucher,
                    'consumer_name' => optional($row->consumer)->name,
                    'receipt_code' => $row->kode_transaksi,
                    'kode_struk' => $row->kode_struk,
                    'used_at' => optional($row->voucher_applied_at)->toIso8601String(),
                    'receipt_status' => $row->status,
                ];
            })
            ->values();

        $manualVouchers = VoucherScanLog::with(['rewardClaim.reward', 'rewardClaim.userProfile.userPublic', 'dailyDealRedemption.dailyDeal', 'dailyDealRedemption.userPublic'])
            ->where('scanned_by_merchant_id', $merchant->id)
            ->whereBetween('scan_time', [$start, $end])
            ->where('result_status', 'valid')
            ->where('scan_mode', 'cashier')
            ->orderByDesc('scan_time')
            ->get()
            ->map(function (VoucherScanLog $log) {
                return [
                    'type' => 'manual',
                    'type_label' => 'Scan manual kasir',
                    'voucher_name' => optional(optional($log->rewardClaim)->reward)->title
                        ?: optional(optional($log->dailyDealRedemption)->dailyDeal)->title,
                    'voucher_code' => optional($log->rewardClaim)->kode_voucher
                        ?: optional($log->dailyDealRedemption)->kode_voucher,
                    'consumer_name' => optional(optional(optional($log->rewardClaim)->userProfile)->userPublic)->name
                        ?: optional(optional($log->dailyDealRedemption)->userPublic)->name,
                    'receipt_code' => null,
                    'kode_struk' => null,
                    'used_at' => optional($log->scan_time)->toIso8601String(),
                    'receipt_status' => null,
                ];
            })
            ->values();

        $vouchers = $autoVouchers->concat($manualVouchers)
            ->sortByDesc(fn (array $row) => (string) ($row['used_at'] ?? ''))
            ->values()
            ->all();

        $summary = [
            'total_transactions' => $transactions->count(),
            'confirmed_count' => $confirmed->count(),
            'scanned_count' => $scanned->count(),
            'waiting_count' => $waiting->count(),
            'cancelled_count' => $cancelled->count(),
            'expired_count' => $expired->count(),
            'confirmed_total' => (int) $confirmed->sum('total_belanja'),
            'pending_total' => (int) $scanned->sum('total_belanja'),
            'waiting_total' => (int) $waiting->sum('total_belanja'),
            'points_active' => $pointsActive,
            'points_pending' => $pointsPending,
            'points_cancelled' => (int) $cancelled->sum('poin'),
            'point_cost_active' => $pointsActive * (int) config('points.value_per_point', 10),
            'voucher_auto_count' => $autoVouchers->count(),
            'voucher_manual_count' => $manualVouchers->count(),
            'voucher_used_count' => count($vouchers),
            'daily_limit' => ReceiptTransactionService::DAILY_LIMIT,
            'daily_used' => $this->receipts->dailyUsed($merchant),
        ];

        $closure = MerchantDailyClosure::with('closedBy')
            ->where('merchant_id', $merchant->id)
            ->whereDate('report_date', $date)
            ->first();

        return [
            'date' => $date,
            'timezone' => config('app.timezone'),
            'merchant' => [
                'id' => $merchant->id,
                'name' => $merchant->title,
            ],
            'summary' => $summary,
            'closure' => $this->formatClosure($closure),
            'transactions' => $transactions->map(function (ReceiptTransaction $row) {
                $formatted = $this->receipts->formatForMerchant($row);
                unset($formatted['qr_token']);

                return $formatted;
            })->values()->all(),
            'vouchers' => $vouchers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function close(Merchant $merchant, User $user, string $date, ?string $note = null): array
    {
        $day = Carbon::parse($date)->startOfDay();

        if ($day->gt(now()->endOfDay())) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal laporan belum berjalan.',
            ]);
        }

        $existing = MerchantDailyClosure::where('merchant_id', $merchant->id)
            ->whereDate('report_date', $date)
            ->first();

        if ($existing) {
            throw ValidationException::withMessages([
                'date' => 'Laporan tanggal ini sudah ditandai sudah dicek.',
            ]);
        }

        $report = $this->daily($merchant, $date);

        $closure = MerchantDailyClosure::create([
            'merchant_id' => $merchant->id,
            'report_date' => $date,
            'closed_by' => $user->id,
            'closed_at' => now(),
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'summary' => $report['summary'],
        ]);

        return $this->formatClosure($closure->load('closedBy'));
    }

    public function csv(Merchant $merchant, string $date): string
    {
        $report = $this->daily($merchant, $date);

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, [
            'Kode Transaksi',
            'Tanggal',
            'No. Struk',
            'Total Belanja',
            'Point',
            'Status',
            'Kasir',
            'Konsumen',
            'Voucher Terpakai',
            'Waktu Scan',
            'Waktu Selesai',
            'Waktu Batal',
        ]);

        foreach ($report['transactions'] as $row) {
            fputcsv($stream, [
                $row['kode_transaksi'] ?? '',
                $row['created_at'] ?? '',
                $row['kode_struk'] ?? '',
                $row['total_belanja'] ?? 0,
                $row['poin'] ?? 0,
                $row['status_label'] ?? ($row['status'] ?? ''),
                $row['cashier_name'] ?? '',
                $row['consumer_name'] ?? '',
                $row['voucher_name'] ?? '',
                $row['scanned_at'] ?? '',
                $row['confirmed_at'] ?? '',
                $row['cancelled_at'] ?? '',
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF" . (string) $csv;
    }

    /**
     * Laporan admin lintas unit untuk rentang tanggal.
     *
     * @return array<string, mixed>
     */
    public function adminReport(?int $merchantId, string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();

        $query = ReceiptTransaction::with(['merchant', 'consumer', 'cashier', 'rewardClaim.reward', 'dailyDealRedemption.dailyDeal'])
            ->whereBetween('created_at', [$start, $end])
            ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $transactions = (clone $query)->get();

        $confirmed = $transactions->where('status', ReceiptTransaction::STATUS_CONFIRMED);
        $pointsActive = (int) $confirmed->sum('poin');
        $autoVouchers = $transactions->filter(fn (ReceiptTransaction $row) => ($row->reward_claim_id || $row->daily_deal_redemption_id)
            && in_array($row->status, [ReceiptTransaction::STATUS_SCANNED, ReceiptTransaction::STATUS_CONFIRMED], true));

        $manualVouchers = VoucherScanLog::query()
            ->whereBetween('scan_time', [$start, $end])
            ->where('result_status', 'valid')
            ->where('scan_mode', 'cashier')
            ->when($merchantId, fn ($q) => $q->where('scanned_by_merchant_id', $merchantId))
            ->count();

        $byMerchant = $transactions
            ->groupBy('merchant_id')
            ->map(function ($rows, $merchantIdKey) {
                $first = $rows->first();

                return [
                    'merchant_id' => $merchantIdKey,
                    'merchant_name' => optional($first->merchant)->title ?? '-',
                    'total_transactions' => $rows->count(),
                    'confirmed_count' => $rows->where('status', ReceiptTransaction::STATUS_CONFIRMED)->count(),
                    'confirmed_total' => (int) $rows->where('status', ReceiptTransaction::STATUS_CONFIRMED)->sum('total_belanja'),
                    'points_active' => (int) $rows->where('status', ReceiptTransaction::STATUS_CONFIRMED)->sum('poin'),
                    'voucher_auto_count' => $rows->filter(fn (ReceiptTransaction $row) => ($row->reward_claim_id || $row->daily_deal_redemption_id)
                        && in_array($row->status, [ReceiptTransaction::STATUS_SCANNED, ReceiptTransaction::STATUS_CONFIRMED], true))->count(),
                ];
            })
            ->sortByDesc('confirmed_total')
            ->values()
            ->all();

        return [
            'from' => $from,
            'to' => $to,
            'merchant_id' => $merchantId,
            'summary' => [
                'total_transactions' => $transactions->count(),
                'confirmed_count' => $confirmed->count(),
                'scanned_count' => $transactions->where('status', ReceiptTransaction::STATUS_SCANNED)->count(),
                'waiting_count' => $transactions->where('status', ReceiptTransaction::STATUS_WAITING)->count(),
                'cancelled_count' => $transactions->where('status', ReceiptTransaction::STATUS_CANCELLED)->count(),
                'expired_count' => $transactions->where('status', ReceiptTransaction::STATUS_EXPIRED)->count(),
                'confirmed_total' => (int) $confirmed->sum('total_belanja'),
                'points_active' => $pointsActive,
                'point_cost_active' => $pointsActive * (int) config('points.value_per_point', 10),
                'voucher_auto_count' => $autoVouchers->count(),
                'voucher_manual_count' => $manualVouchers,
                'voucher_used_count' => $autoVouchers->count() + $manualVouchers,
            ],
            'by_merchant' => $byMerchant,
            'transactions' => $transactions->map(function (ReceiptTransaction $row) {
                $formatted = $this->receipts->formatForMerchant($row);
                unset($formatted['qr_token']);
                $formatted['merchant_name'] = optional($row->merchant)->title;

                return $formatted;
            })->values()->all(),
        ];
    }

    public function adminCsv(?int $merchantId, string $from, string $to): string
    {
        $report = $this->adminReport($merchantId, $from, $to);

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, [
            'Merchant',
            'Kode Transaksi',
            'Tanggal',
            'No. Struk',
            'Total Belanja',
            'Point',
            'Status',
            'Kasir',
            'Konsumen',
            'Voucher Terpakai',
            'Waktu Scan',
            'Waktu Selesai',
            'Waktu Batal',
        ]);

        foreach ($report['transactions'] as $row) {
            fputcsv($stream, [
                $row['merchant_name'] ?? '',
                $row['kode_transaksi'] ?? '',
                $row['created_at'] ?? '',
                $row['kode_struk'] ?? '',
                $row['total_belanja'] ?? 0,
                $row['poin'] ?? 0,
                $row['status_label'] ?? ($row['status'] ?? ''),
                $row['cashier_name'] ?? '',
                $row['consumer_name'] ?? '',
                $row['voucher_name'] ?? '',
                $row['scanned_at'] ?? '',
                $row['confirmed_at'] ?? '',
                $row['cancelled_at'] ?? '',
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF" . (string) $csv;
    }

    /**
     * @return array{start: Carbon, end: Carbon}
     */
    private function dayBounds(string $date): array
    {
        $start = Carbon::parse($date)->startOfDay();

        return [$start, (clone $start)->endOfDay()];
    }

    private function formatClosure(?MerchantDailyClosure $closure): array
    {
        if (! $closure) {
            return [
                'closed' => false,
                'closed_at' => null,
                'closed_by_name' => null,
                'note' => null,
            ];
        }

        return [
            'closed' => true,
            'closed_at' => optional($closure->closed_at)->toIso8601String(),
            'closed_by_name' => optional($closure->closedBy)->name,
            'note' => $closure->note,
        ];
    }
}
