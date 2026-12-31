<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\ReceiptTransaction;
use App\Models\RewardClaim;
use App\Models\UserPublic;
use App\Models\VoucherScanLog;

class VoucherRedemptionService
{
    public const MODE_CASHIER = 'cashier';
    public const MODE_CONSUMER_SELF = 'consumer_self';
    public const MODE_AUTO_RECEIPT = 'auto_receipt';

    /**
     * Validasi lalu pakai voucher. Dipakai endpoint kasir (mode cashier)
     * dan endpoint konsumen sementara (mode consumer_self) supaya aturan
     * validitas dan update atomiknya tetap satu sumber.
     *
     * @return array<string, mixed> payload + message
     */
    public function redeem(
        string $kodeVoucher,
        string $mode,
        ?Merchant $merchant = null,
        ?UserPublic $consumer = null
    ): array {
        $kodeVoucher = trim($kodeVoucher);

        $voucher = RewardClaim::with(['reward.merchant', 'userProfile.userPublic'])
            ->where('kode_voucher', $kodeVoucher)
            ->first();

        if (!$voucher) {
            $this->recordLog(null, $mode, $merchant, $consumer, 'not_found');

            return $this->payload(null, $merchant, false, $kodeVoucher, 'Voucher tidak ditemukan');
        }

        if ($mode === self::MODE_CONSUMER_SELF) {
            $profileId = $consumer ? optional($consumer->profile)->id : null;

            if (!$profileId || (int) $voucher->user_profile_id !== (int) $profileId) {
                $this->recordLog($voucher, $mode, $merchant, $consumer, 'not_owner');

                return $this->payload($voucher, $merchant, false, $kodeVoucher, 'Voucher ini bukan milik akun Anda');
            }
        } else {
            $rewardMerchantId = optional($voucher->reward)->merchant_id;

            if ($merchant && $rewardMerchantId && (int) $rewardMerchantId !== (int) $merchant->id) {
                $this->recordLog($voucher, $mode, $merchant, $consumer, 'invalid_merchant');

                return $this->payload($voucher, $merchant, false, $kodeVoucher, 'Voucher ini bukan untuk merchant ini');
            }
        }

        if ($voucher->expires_at && now()->gt($voucher->expires_at)) {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'expired');

            return $this->payload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah kadaluarsa');
        }

        if ($voucher->status === 'terpakai') {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'used');

            return $this->payload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah digunakan');
        }

        if ($voucher->status !== 'aktif') {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'inactive');

            return $this->payload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah tidak aktif');
        }

        $usedMerchantId = $merchant ? $merchant->id : optional($voucher->reward)->merchant_id;

        // Update atomik: dua pemindaian bersamaan hanya satu yang berhasil
        // mengubah status dari 'aktif' menjadi 'terpakai'.
        $updated = RewardClaim::whereKey($voucher->id)
            ->where('status', 'aktif')
            ->update([
                'status' => 'terpakai',
                'used_at' => now(),
                'used_merchant_id' => $usedMerchantId,
            ]);

        if (!$updated) {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'used');

            $fresh = $voucher->fresh(['reward.merchant', 'userProfile.userPublic']);

            return $this->payload($fresh, $merchant, false, $kodeVoucher, 'Voucher sudah digunakan');
        }

        $this->recordLog($voucher, $mode, $merchant, $consumer, 'valid');

        $fresh = $voucher->fresh(['reward.merchant', 'userProfile.userPublic']);

        return $this->payload($fresh, $merchant, true, $kodeVoucher, 'Voucher valid');
    }

    /**
     * Cari satu voucher aktif milik konsumen yang berlaku untuk merchant ini.
     * Prioritas: nilai reward (point) terbesar, lalu kedaluwarsa paling dekat.
     */
    public function findAutoVoucher(Merchant $merchant, UserPublic $consumer): ?RewardClaim
    {
        $profileId = optional($consumer->profile)->id;

        if (! $profileId) {
            return null;
        }

        return RewardClaim::query()
            ->select('reward_claims.*')
            ->join('rewards', 'rewards.id', '=', 'reward_claims.reward_id')
            ->where('reward_claims.user_profile_id', $profileId)
            ->where('reward_claims.status', 'aktif')
            ->where(function ($query) {
                $query->whereNull('reward_claims.expires_at')
                    ->orWhere('reward_claims.expires_at', '>=', now());
            })
            ->where('rewards.merchant_id', $merchant->id)
            ->orderByDesc('rewards.point')
            ->orderBy('reward_claims.expires_at')
            ->orderBy('reward_claims.id')
            ->with(['reward.merchant'])
            ->first();
    }

    /**
     * Pakai voucher otomatis saat konsumen memindai QR Code Struk.
     * Mengembalikan true bila voucher berhasil ditandai terpakai.
     */
    public function applyAutoToReceipt(
        RewardClaim $voucher,
        ReceiptTransaction $receipt,
        Merchant $merchant,
        UserPublic $consumer
    ): bool {
        $rewardMerchantId = optional($voucher->reward)->merchant_id;

        if ((int) $rewardMerchantId !== (int) $merchant->id) {
            $this->recordLog($voucher, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'invalid_merchant', $receipt->id);

            return false;
        }

        if ($voucher->expires_at && now()->gt($voucher->expires_at)) {
            $this->recordLog($voucher, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'expired', $receipt->id);

            return false;
        }

        if ($voucher->status !== 'aktif') {
            $this->recordLog($voucher, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'inactive', $receipt->id);

            return false;
        }

        $updated = RewardClaim::whereKey($voucher->id)
            ->where('status', 'aktif')
            ->update([
                'status' => 'terpakai',
                'used_at' => now(),
                'used_merchant_id' => $merchant->id,
            ]);

        if (! $updated) {
            $this->recordLog($voucher, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'used', $receipt->id);

            return false;
        }

        $this->recordLog($voucher, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'valid', $receipt->id);

        return true;
    }

    /**
     * Kembalikan voucher yang terpakai otomatis bila transaksi struk dibatalkan
     * sebelum dikonfirmasi kasir.
     */
    public function revertAutoForReceipt(
        ReceiptTransaction $receipt,
        Merchant $merchant,
        ?UserPublic $consumer = null
    ): void {
        $claimId = $receipt->reward_claim_id;

        if (! $claimId) {
            return;
        }

        $claim = RewardClaim::find($claimId);

        if (! $claim) {
            return;
        }

        $updated = RewardClaim::whereKey($claimId)
            ->where('status', 'terpakai')
            ->update([
                'status' => 'aktif',
                'used_at' => null,
                'used_merchant_id' => null,
            ]);

        if ($updated) {
            $this->recordLog($claim, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'reverted', $receipt->id);
        }
    }

    private function payload(
        ?RewardClaim $voucher,
        ?Merchant $merchant,
        bool $isValid,
        string $kodeVoucher,
        string $message
    ): array {
        $rewardMerchant = optional(optional($voucher)->reward)->merchant;

        return [
            'voucher_name' => $voucher?->reward?->title ?? '-',
            'merchant_name' => $merchant?->title ?? $rewardMerchant?->title ?? '-',
            'expired_at' => $voucher?->expires_at
                ? $voucher->expires_at->format('d F Y')
                : '-',
            'voucher_code' => $kodeVoucher,
            'user_name' => optional(optional($voucher?->userProfile)->userPublic)->name ?? '-',
            'is_valid' => $isValid,
            'message' => $message,
        ];
    }

    private function recordLog(
        ?RewardClaim $voucher,
        string $mode,
        ?Merchant $merchant,
        ?UserPublic $consumer,
        string $status,
        ?int $receiptTransactionId = null
    ): void {
        VoucherScanLog::create([
            'reward_claim_id' => $voucher?->id,
            'receipt_transaction_id' => $receiptTransactionId,
            'scanned_by_merchant_id' => in_array($mode, [self::MODE_CASHIER, self::MODE_AUTO_RECEIPT], true) ? $merchant?->id : null,
            'scanned_by_user_id' => in_array($mode, [self::MODE_CONSUMER_SELF, self::MODE_AUTO_RECEIPT], true) ? $consumer?->id : null,
            'scan_mode' => $mode,
            'result_status' => $status,
            'scan_time' => now(),
        ]);
    }
}
