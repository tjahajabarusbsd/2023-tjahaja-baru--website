<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\RewardClaim;
use App\Models\UserPublic;
use App\Models\VoucherScanLog;

class VoucherRedemptionService
{
    public const MODE_CASHIER = 'cashier';
    public const MODE_CONSUMER_SELF = 'consumer_self';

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
        string $status
    ): void {
        VoucherScanLog::create([
            'reward_claim_id' => $voucher?->id,
            'scanned_by_merchant_id' => $mode === self::MODE_CASHIER ? $merchant?->id : null,
            'scanned_by_user_id' => $mode === self::MODE_CONSUMER_SELF ? $consumer?->id : null,
            'scan_mode' => $mode,
            'result_status' => $status,
            'scan_time' => now(),
        ]);
    }
}
