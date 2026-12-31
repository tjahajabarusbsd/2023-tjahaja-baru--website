<?php

namespace App\Services\Receipt;

use App\Models\Merchant;
use App\Models\Notification;
use App\Models\PointTransaction;
use App\Models\ReceiptTransaction;
use App\Models\UserPublic;
use App\Services\PointService;
use App\Services\VoucherRedemptionService;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Belanja unit grup lewat QR Code Struk (alur manual di portal merchant).
 *
 * Status: waiting (QR aktif, belum discan) -> scanned (Point tertunda) ->
 * confirmed (Point aktif). Bisa menjadi cancelled (kasir batal) atau expired
 * (QR lewat masa berlaku sebelum discan).
 */
class ReceiptTransactionService
{
    public const MIN_TOTAL = 50000;
    public const MAX_TOTAL = 5000000;
    public const POINTS_PER_RUPIAH = 1000;
    public const DAILY_LIMIT = 20;
    public const QR_TTL_MINUTES = 10;
    public const TOKEN_PREFIX = 'STRUK-';

    public function __construct(
        private readonly PointService $points,
        private readonly VoucherRedemptionService $vouchers
    ) {
    }

    public static function isReceiptToken(?string $code): bool
    {
        return str_starts_with((string) $code, self::TOKEN_PREFIX);
    }

    public function createQr(
        Merchant $merchant,
        User $cashier,
        int $totalBelanja,
        ?string $kodeStruk,
        bool $tanpaNomor
    ): ReceiptTransaction {
        if ($totalBelanja < self::MIN_TOTAL) {
            throw ValidationException::withMessages([
                'total_belanja' => ['Minimal belanja Rp50.000 untuk mendapatkan Point.'],
            ]);
        }

        if ($totalBelanja > self::MAX_TOTAL) {
            throw ValidationException::withMessages([
                'total_belanja' => ['Maksimal total belanja Rp5.000.000 per struk.'],
            ]);
        }

        $kodeStruk = $tanpaNomor ? null : trim((string) $kodeStruk);

        if (! $tanpaNomor && $kodeStruk === '') {
            throw ValidationException::withMessages([
                'kode_struk' => ['Isi nomor struk.'],
            ]);
        }

        if ($kodeStruk !== null && Str::length($kodeStruk) > 40) {
            throw ValidationException::withMessages([
                'kode_struk' => ['Nomor struk maksimal 40 karakter.'],
            ]);
        }

        return DB::transaction(function () use ($merchant, $cashier, $totalBelanja, $kodeStruk) {
            if (
                $kodeStruk !== null
                && ReceiptTransaction::where('merchant_id', $merchant->id)
                    ->where('kode_struk', $kodeStruk)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'kode_struk' => ['Nomor struk sudah dipakai.'],
                ]);
            }

            $todayCount = ReceiptTransaction::where('merchant_id', $merchant->id)
                ->whereDate('created_at', now()->toDateString())
                ->count();

            if ($todayCount >= self::DAILY_LIMIT) {
                throw ValidationException::withMessages([
                    'total_belanja' => ['Batas ' . self::DAILY_LIMIT . ' transaksi struk per hari sudah tercapai.'],
                ]);
            }

            $poin = intdiv($totalBelanja, self::POINTS_PER_RUPIAH);
            $prefix = 'STR-' . now()->format('ymd') . '-';
            $seq = $todayCount + 1;

            do {
                $kodeTransaksi = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                $seq++;
            } while (
                ReceiptTransaction::where('merchant_id', $merchant->id)
                    ->where('kode_transaksi', $kodeTransaksi)
                    ->exists()
            );

            return ReceiptTransaction::create([
                'merchant_id' => $merchant->id,
                'user_merchant_id' => $cashier->id,
                'kode_transaksi' => $kodeTransaksi,
                'kode_struk' => $kodeStruk,
                'qr_token' => self::TOKEN_PREFIX . Str::upper(Str::random(36)),
                'total_belanja' => $totalBelanja,
                'poin' => $poin,
                'status' => ReceiptTransaction::STATUS_WAITING,
                'qr_expires_at' => now()->addMinutes(self::QR_TTL_MINUTES),
            ]);
        });
    }

    /**
     * Dipanggil dari POST /qr/consumer-scan setelah token dikenali.
     *
     * @return array<string, mixed>
     */
    public function scan(UserPublic $user, string $token): array
    {
        $receipt = ReceiptTransaction::where('qr_token', trim($token))->first();

        if (! $receipt) {
            throw new RuntimeException('QR struk tidak ditemukan. Periksa kembali kode yang dipindai.', 404);
        }

        $outcome = DB::transaction(function () use ($user, $receipt) {
            /** @var ReceiptTransaction|null $locked */
            $locked = ReceiptTransaction::where('id', $receipt->id)->lockForUpdate()->first();

            if (! $locked) {
                return ['error' => ['Struk tidak ditemukan.', 404]];
            }

            if (
                $locked->status === ReceiptTransaction::STATUS_WAITING
                && $locked->qr_expires_at
                && $locked->qr_expires_at->isPast()
            ) {
                $locked->forceFill([
                    'status' => ReceiptTransaction::STATUS_EXPIRED,
                    'expired_at' => now(),
                ])->save();
            }

            if ($locked->status === ReceiptTransaction::STATUS_EXPIRED) {
                return ['error' => ['QR struk sudah kedaluwarsa. Minta kasir membuat QR baru.', 400]];
            }

            if ($locked->status === ReceiptTransaction::STATUS_CANCELLED) {
                return ['error' => ['QR struk sudah dibatalkan oleh kasir.', 400]];
            }

            if ($locked->status === ReceiptTransaction::STATUS_CONFIRMED) {
                return ['error' => ['Struk ini sudah selesai dikonfirmasi.', 400]];
            }

            if ($locked->status === ReceiptTransaction::STATUS_SCANNED) {
                $message = (int) $locked->user_public_id === (int) $user->id
                    ? 'Kamu sudah memindai QR struk ini. Tunggu kasir menekan Transaksi selesai.'
                    : 'QR struk ini sudah dipindai konsumen lain.';

                return ['error' => [$message, 400]];
            }

            $merchantName = optional($locked->merchant)->title ?? 'Merchant THETA';

            $award = $this->points->award($user, (int) $locked->poin, PointService::RULE_RECEIPT_TRANSACTION, [
                'source' => $locked,
                'merchant_id' => $locked->merchant_id,
                'idempotency_key' => 'receipt:' . $locked->id,
                'count_toward_cap' => false,
                'status' => 'pending',
                'title' => 'Belanja di ' . $merchantName,
                'note' => 'Struk ' . $locked->kode_transaksi . ' · Total Rp' . number_format((int) $locked->total_belanja, 0, ',', '.'),
                'activity_type' => 'Belanja',
            ]);

            if (($award['awarded'] ?? 0) <= 0) {
                return ['error' => ['Point untuk struk ini tidak bisa dibuat. Hubungi admin.', 400]];
            }

            // Auto-use satu voucher aktif milik konsumen yang berlaku di merchant ini.
            // Prioritas: voucher Deal Hari Ini (kedaluwarsa 23:59 WIB), lalu voucher Reward.
            $voucherApplied = false;
            $voucherInfo = null;
            $appliedRewardClaimId = null;
            $appliedDailyDealId = null;
            $merchant = $locked->merchant ?: Merchant::find($locked->merchant_id);

            if ($merchant) {
                $dealVoucher = $this->vouchers->findAutoDailyDeal($merchant, $user);

                if ($dealVoucher && $this->vouchers->applyAutoDealToReceipt($dealVoucher, $locked, $merchant, $user)) {
                    $voucherApplied = true;
                    $appliedDailyDealId = $dealVoucher->id;
                    $voucherInfo = [
                        'claim_id' => (string) $dealVoucher->id,
                        'title' => optional($dealVoucher->dailyDeal)->title,
                        'merchant_name' => $merchantName,
                        'kode_voucher' => $dealVoucher->kode_voucher,
                        'expired_at' => optional($dealVoucher->expires_at)->toIso8601String(),
                        'source' => 'daily_deal',
                    ];
                } else {
                    $voucher = $this->vouchers->findAutoVoucher($merchant, $user);

                    if ($voucher && $this->vouchers->applyAutoToReceipt($voucher, $locked, $merchant, $user)) {
                        $voucherApplied = true;
                        $appliedRewardClaimId = $voucher->id;
                        $voucherInfo = [
                            'claim_id' => (string) $voucher->id,
                            'title' => optional($voucher->reward)->title,
                            'merchant_name' => $merchantName,
                            'kode_voucher' => $voucher->kode_voucher,
                            'expired_at' => optional($voucher->expires_at)->toIso8601String(),
                            'source' => 'reward',
                        ];
                    }
                }
            }

            $locked->forceFill([
                'status' => ReceiptTransaction::STATUS_SCANNED,
                'user_public_id' => $user->id,
                'scanned_at' => now(),
                'point_transaction_id' => $award['transaction_id'],
                'reward_claim_id' => $appliedRewardClaimId,
                'daily_deal_redemption_id' => $appliedDailyDealId,
                'voucher_applied_at' => $voucherApplied ? now() : null,
            ])->save();

            $message = 'Point +' . $locked->poin . ' menunggu konfirmasi kasir.';
            if ($voucherApplied && $voucherInfo) {
                $message .= ' Voucher "' . $voucherInfo['title'] . '" terpakai otomatis.';
            }

            return ['result' => [
                'type' => 'receipt',
                'title' => 'Struk tercatat',
                'message' => $message,
                'receipt_id' => (string) $locked->id,
                'merchant_name' => $merchantName,
                'kode_transaksi' => $locked->kode_transaksi,
                'kode_struk' => $locked->kode_struk,
                'total_belanja' => (int) $locked->total_belanja,
                'points_pending' => (int) $locked->poin,
                'status' => $locked->status,
                'status_label' => 'Menunggu konfirmasi kasir',
                'voucher_applied' => $voucherApplied,
                'voucher' => $voucherInfo,
                'scanned_at' => optional($locked->scanned_at)->toIso8601String(),
            ]];
        });

        if (isset($outcome['error'])) {
            throw new RuntimeException($outcome['error'][0], $outcome['error'][1]);
        }

        return $outcome['result'];
    }

    public function confirm(Merchant $merchant, int $receiptId, User $cashier): ReceiptTransaction
    {
        $outcome = DB::transaction(function () use ($merchant, $receiptId, $cashier) {
            /** @var ReceiptTransaction|null $receipt */
            $receipt = ReceiptTransaction::where('merchant_id', $merchant->id)
                ->where('id', $receiptId)
                ->lockForUpdate()
                ->first();

            if (! $receipt) {
                return ['error' => ['Struk tidak ditemukan.', 404]];
            }

            if (
                $receipt->status === ReceiptTransaction::STATUS_WAITING
                && $receipt->qr_expires_at
                && $receipt->qr_expires_at->isPast()
            ) {
                $receipt->forceFill([
                    'status' => ReceiptTransaction::STATUS_EXPIRED,
                    'expired_at' => now(),
                ])->save();

                return ['error' => ['QR struk sudah kedaluwarsa. Buat QR baru.', 400]];
            }

            if ($receipt->status === ReceiptTransaction::STATUS_CONFIRMED) {
                return ['receipt' => $receipt];
            }

            if ($receipt->status === ReceiptTransaction::STATUS_WAITING) {
                return ['error' => ['Konsumen belum memindai QR struk.', 400]];
            }

            if ($receipt->status === ReceiptTransaction::STATUS_CANCELLED) {
                return ['error' => ['Struk sudah dibatalkan.', 400]];
            }

            if ($receipt->status === ReceiptTransaction::STATUS_EXPIRED) {
                return ['error' => ['QR struk sudah kedaluwarsa. Buat QR baru.', 400]];
            }

            $note = 'Struk ' . $receipt->kode_transaksi
                . ' · Total Rp' . number_format((int) $receipt->total_belanja, 0, ',', '.');

            if ($receipt->point_transaction_id) {
                $pending = PointTransaction::find($receipt->point_transaction_id);

                if ($pending) {
                    $this->points->activatePending($pending, [
                        'activity_type' => 'Belanja',
                        'title' => 'Belanja di ' . ($merchant->title ?? 'Merchant THETA'),
                        'note' => $note,
                    ]);
                }
            }

            $receipt->forceFill([
                'status' => ReceiptTransaction::STATUS_CONFIRMED,
                'confirmed_at' => now(),
                'confirmed_by' => $cashier->id,
                'reconciled_at' => now(),
            ])->save();

            if ($receipt->user_public_id) {
                $receipt->loadMissing(['rewardClaim.reward', 'dailyDealRedemption.dailyDeal']);
                $voucherTitle = optional(optional($receipt->rewardClaim)->reward)->title
                    ?: optional(optional($receipt->dailyDealRedemption)->dailyDeal)->title;
                Notification::create([
                    'user_public_id' => $receipt->user_public_id,
                    'source_type' => ReceiptTransaction::class,
                    'source_id' => $receipt->id,
                    'category' => 'Belanja',
                    'title' => 'Point belanja masuk',
                    'description' => '+' . $receipt->poin . ' Point dari belanja di '
                        . ($merchant->title ?? 'Merchant THETA') . ' sudah aktif.'
                        . ($voucherTitle ? ' Voucher "' . $voucherTitle . '" terpakai otomatis.' : ''),
                    'is_read' => false,
                ]);
            }

            return ['receipt' => $receipt];
        });

        if (isset($outcome['error'])) {
            throw new RuntimeException($outcome['error'][0], $outcome['error'][1]);
        }

        return $outcome['receipt'];
    }

    public function cancel(Merchant $merchant, int $receiptId, User $cashier, ?string $reason = null): ReceiptTransaction
    {
        $outcome = DB::transaction(function () use ($merchant, $receiptId, $cashier, $reason) {
            /** @var ReceiptTransaction|null $receipt */
            $receipt = ReceiptTransaction::where('merchant_id', $merchant->id)
                ->where('id', $receiptId)
                ->lockForUpdate()
                ->first();

            if (! $receipt) {
                return ['error' => ['Struk tidak ditemukan.', 404]];
            }

            if ($receipt->status === ReceiptTransaction::STATUS_CANCELLED) {
                return ['receipt' => $receipt];
            }

            if ($receipt->status === ReceiptTransaction::STATUS_CONFIRMED) {
                return ['error' => ['Transaksi sudah selesai, tidak bisa dibatalkan.', 400]];
            }

            if ($receipt->point_transaction_id) {
                $pending = PointTransaction::find($receipt->point_transaction_id);

                if ($pending) {
                    $this->points->cancelPending($pending);
                }
            }

            if ($receipt->reward_claim_id || $receipt->daily_deal_redemption_id) {
                $consumer = $receipt->user_public_id ? UserPublic::find($receipt->user_public_id) : null;
                $this->vouchers->revertAutoForReceipt($receipt, $merchant, $consumer);
            }

            $receipt->forceFill([
                'status' => ReceiptTransaction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $cashier->id,
                'cancel_reason' => $reason !== null ? Str::limit(trim($reason), 200, '') : null,
                'reward_claim_id' => null,
                'daily_deal_redemption_id' => null,
                'voucher_applied_at' => null,
            ])->save();

            if ($receipt->user_public_id) {
                Notification::create([
                    'user_public_id' => $receipt->user_public_id,
                    'source_type' => ReceiptTransaction::class,
                    'source_id' => $receipt->id,
                    'category' => 'Belanja',
                    'title' => 'Point belanja dibatalkan',
                    'description' => 'Point dari struk ' . $receipt->kode_transaksi
                        . ' di ' . ($merchant->title ?? 'Merchant THETA') . ' dibatalkan oleh kasir.',
                    'is_read' => false,
                ]);
            }

            return ['receipt' => $receipt];
        });

        if (isset($outcome['error'])) {
            throw new RuntimeException($outcome['error'][0], $outcome['error'][1]);
        }

        return $outcome['receipt'];
    }

    public function expireDueForMerchant(Merchant $merchant): void
    {
        ReceiptTransaction::where('merchant_id', $merchant->id)
            ->where('status', ReceiptTransaction::STATUS_WAITING)
            ->whereNotNull('qr_expires_at')
            ->where('qr_expires_at', '<', now())
            ->update([
                'status' => ReceiptTransaction::STATUS_EXPIRED,
                'expired_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function dailyUsed(Merchant $merchant): int
    {
        return ReceiptTransaction::where('merchant_id', $merchant->id)
            ->whereDate('created_at', now()->toDateString())
            ->count();
    }

    public function formatForMerchant(ReceiptTransaction $receipt): array
    {
        $receipt->loadMissing(['consumer', 'cashier', 'rewardClaim.reward', 'dailyDealRedemption.dailyDeal']);
        $status = $receipt->status;
        $voucher = $receipt->rewardClaim;
        $dealVoucher = $receipt->dailyDealRedemption;
        $voucherName = optional(optional($voucher)->reward)->title
            ?: optional(optional($dealVoucher)->dailyDeal)->title;
        $voucherCode = $voucher?->kode_voucher ?: $dealVoucher?->kode_voucher;
        $voucherSource = $dealVoucher ? 'daily_deal' : ($voucher ? 'reward' : null);

        return [
            'id' => (string) $receipt->id,
            'kode_transaksi' => $receipt->kode_transaksi,
            'kode_struk' => $receipt->kode_struk,
            'qr_token' => $receipt->qr_token,
            'total_belanja' => (int) $receipt->total_belanja,
            'poin' => (int) $receipt->poin,
            'status' => $status,
            'status_label' => match ($status) {
                ReceiptTransaction::STATUS_WAITING => 'Menunggu scan konsumen',
                ReceiptTransaction::STATUS_SCANNED => 'Menunggu konfirmasi',
                ReceiptTransaction::STATUS_CONFIRMED => 'Selesai',
                ReceiptTransaction::STATUS_CANCELLED => 'Dibatalkan',
                ReceiptTransaction::STATUS_EXPIRED => 'Kedaluwarsa',
                default => 'Struk',
            },
            'status_tone' => match ($status) {
                ReceiptTransaction::STATUS_CONFIRMED => 'success',
                ReceiptTransaction::STATUS_SCANNED => 'info',
                ReceiptTransaction::STATUS_WAITING => 'warning',
                default => 'danger',
            },
            'consumer_name' => optional($receipt->consumer)->name,
            'cashier_name' => optional($receipt->cashier)->name,
            'voucher_applied' => (bool) ($voucher || $dealVoucher),
            'voucher_name' => $voucherName,
            'voucher_code' => $voucherCode,
            'voucher_source' => $voucherSource,
            'voucher_used_at' => optional($receipt->voucher_applied_at)->toIso8601String(),
            'reconciled_at' => optional($receipt->reconciled_at)->toIso8601String(),
            'qr_expires_at' => optional($receipt->qr_expires_at)->toIso8601String(),
            'scanned_at' => optional($receipt->scanned_at)->toIso8601String(),
            'confirmed_at' => optional($receipt->confirmed_at)->toIso8601String(),
            'cancelled_at' => optional($receipt->cancelled_at)->toIso8601String(),
            'expired_at' => optional($receipt->expired_at)->toIso8601String(),
            'cancel_reason' => $receipt->cancel_reason,
            'created_at' => optional($receipt->created_at)->toIso8601String(),
        ];
    }
}
