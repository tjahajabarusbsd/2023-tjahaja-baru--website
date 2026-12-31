<?php

namespace App\Services;

use App\Models\DailyDealRedemption;
use App\Models\Merchant;
use App\Models\ReceiptTransaction;
use App\Models\RewardClaim;
use App\Models\UserPublic;
use App\Models\VoucherScanLog;

/**
 * Mesin voucher bersama untuk dua sumber:
 * - RewardClaim (tukar Point katalog Reward)
 * - DailyDealRedemption (tukar Point Deal Hari Ini, kedaluwarsa 23:59 WIB)
 *
 * Dipakai endpoint scan kasir, scan vivo konsumen (bila diaktifkan), auto-use
 * saat QR Code Struk, dan pengembalian voucher bila transaksi struk dibatalkan.
 */
class VoucherRedemptionService
{
    public const MODE_CASHIER = 'cashier';
    public const MODE_CONSUMER_SELF = 'consumer_self';
    public const MODE_AUTO_RECEIPT = 'auto_receipt';

    public const TYPE_REWARD = 'reward';
    public const TYPE_DAILY_DEAL = 'daily_deal';

    /**
     * Validasi lalu pakai voucher (kode Reward atau Deal Hari Ini).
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

        $rewardVoucher = RewardClaim::with(['reward.merchant', 'userProfile.userPublic'])
            ->where('kode_voucher', $kodeVoucher)
            ->first();

        if ($rewardVoucher) {
            return $this->redeemReward($rewardVoucher, $kodeVoucher, $mode, $merchant, $consumer);
        }

        $dealVoucher = DailyDealRedemption::with(['dailyDeal.merchant', 'userPublic'])
            ->where('kode_voucher', $kodeVoucher)
            ->first();

        if ($dealVoucher) {
            return $this->redeemDailyDeal($dealVoucher, $kodeVoucher, $mode, $merchant, $consumer);
        }

        $this->recordLog(null, $mode, $merchant, $consumer, 'not_found');

        return $this->rewardPayload(null, $merchant, false, $kodeVoucher, 'Voucher tidak ditemukan');
    }

    private function redeemReward(
        RewardClaim $voucher,
        string $kodeVoucher,
        string $mode,
        ?Merchant $merchant,
        ?UserPublic $consumer
    ): array {
        if ($mode === self::MODE_CONSUMER_SELF) {
            $profileId = $consumer ? optional($consumer->profile)->id : null;

            if (! $profileId || (int) $voucher->user_profile_id !== (int) $profileId) {
                $this->recordLog($voucher, $mode, $merchant, $consumer, 'not_owner');

                return $this->rewardPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher ini bukan milik akun Anda');
            }
        } else {
            $rewardMerchantId = optional($voucher->reward)->merchant_id;

            if ($merchant && $rewardMerchantId && (int) $rewardMerchantId !== (int) $merchant->id) {
                $this->recordLog($voucher, $mode, $merchant, $consumer, 'invalid_merchant');

                return $this->rewardPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher ini bukan untuk merchant ini');
            }
        }

        if ($voucher->expires_at && now()->gt($voucher->expires_at)) {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'expired');

            return $this->rewardPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah kadaluarsa');
        }

        if ($voucher->status === 'terpakai') {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'used');

            return $this->rewardPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah digunakan');
        }

        if ($voucher->status !== 'aktif') {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'inactive');

            return $this->rewardPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah tidak aktif');
        }

        $usedMerchantId = $merchant ? $merchant->id : optional($voucher->reward)->merchant_id;

        $updated = RewardClaim::whereKey($voucher->id)
            ->where('status', 'aktif')
            ->update([
                'status' => 'terpakai',
                'used_at' => now(),
                'used_merchant_id' => $usedMerchantId,
            ]);

        if (! $updated) {
            $this->recordLog($voucher, $mode, $merchant, $consumer, 'used');
            $fresh = $voucher->fresh(['reward.merchant', 'userProfile.userPublic']);

            return $this->rewardPayload($fresh, $merchant, false, $kodeVoucher, 'Voucher sudah digunakan');
        }

        $this->recordLog($voucher, $mode, $merchant, $consumer, 'valid');
        $fresh = $voucher->fresh(['reward.merchant', 'userProfile.userPublic']);

        return $this->rewardPayload($fresh, $merchant, true, $kodeVoucher, 'Voucher valid');
    }

    private function redeemDailyDeal(
        DailyDealRedemption $voucher,
        string $kodeVoucher,
        string $mode,
        ?Merchant $merchant,
        ?UserPublic $consumer
    ): array {
        if ($mode === self::MODE_CONSUMER_SELF) {
            $ownerId = $consumer?->id;

            if (! $ownerId || (int) $voucher->user_public_id !== (int) $ownerId) {
                $this->recordLog(null, $mode, $merchant, $consumer, 'not_owner', null, $voucher);

                return $this->dailyDealPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher ini bukan milik akun Anda');
            }
        } else {
            $offerMerchantId = optional($voucher->dailyDeal)->merchant_id;

            if ($merchant && $offerMerchantId && (int) $offerMerchantId !== (int) $merchant->id) {
                $this->recordLog(null, $mode, $merchant, $consumer, 'invalid_merchant', null, $voucher);

                return $this->dailyDealPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher ini bukan untuk merchant ini');
            }
        }

        if ($voucher->expires_at && now()->gt($voucher->expires_at)) {
            if ($voucher->status === DailyDealRedemption::STATUS_ACTIVE) {
                $voucher->forceFill(['status' => DailyDealRedemption::STATUS_EXPIRED])->save();
            }

            $this->recordLog(null, $mode, $merchant, $consumer, 'expired', null, $voucher);

            return $this->dailyDealPayload($voucher->fresh(), $merchant, false, $kodeVoucher, 'Voucher sudah kadaluarsa');
        }

        if ($voucher->status === DailyDealRedemption::STATUS_USED) {
            $this->recordLog(null, $mode, $merchant, $consumer, 'used', null, $voucher);

            return $this->dailyDealPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah digunakan');
        }

        if ($voucher->status !== DailyDealRedemption::STATUS_ACTIVE) {
            $this->recordLog(null, $mode, $merchant, $consumer, 'inactive', null, $voucher);

            return $this->dailyDealPayload($voucher, $merchant, false, $kodeVoucher, 'Voucher sudah tidak aktif');
        }

        $usedMerchantId = $merchant ? $merchant->id : optional($voucher->dailyDeal)->merchant_id;

        $updated = DailyDealRedemption::whereKey($voucher->id)
            ->where('status', DailyDealRedemption::STATUS_ACTIVE)
            ->update([
                'status' => DailyDealRedemption::STATUS_USED,
                'used_at' => now(),
                'used_merchant_id' => $usedMerchantId,
            ]);

        if (! $updated) {
            $this->recordLog(null, $mode, $merchant, $consumer, 'used', null, $voucher);
            $fresh = $voucher->fresh(['dailyDeal.merchant', 'userPublic']);

            return $this->dailyDealPayload($fresh, $merchant, false, $kodeVoucher, 'Voucher sudah digunakan');
        }

        $this->recordLog(null, $mode, $merchant, $consumer, 'valid', null, $voucher);
        $fresh = $voucher->fresh(['dailyDeal.merchant', 'userPublic']);

        return $this->dailyDealPayload($fresh, $merchant, true, $kodeVoucher, 'Voucher valid');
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
     * Cari voucher Deal Hari Ini aktif untuk merchant ini (kedaluwarsa hari ini
     * diprioritaskan sebelum voucher Reward biasa).
     */
    public function findAutoDailyDeal(Merchant $merchant, UserPublic $consumer): ?DailyDealRedemption
    {
        $profileId = optional($consumer->profile)->id;

        if (! $profileId) {
            return null;
        }

        return DailyDealRedemption::query()
            ->select('daily_deal_redemptions.*')
            ->join('daily_deals', 'daily_deals.id', '=', 'daily_deal_redemptions.daily_deal_id')
            ->where('daily_deal_redemptions.user_profile_id', $profileId)
            ->where('daily_deal_redemptions.status', DailyDealRedemption::STATUS_ACTIVE)
            ->where(function ($query) {
                $query->whereNull('daily_deal_redemptions.expires_at')
                    ->orWhere('daily_deal_redemptions.expires_at', '>', now());
            })
            // Jangan filter daily_deals.aktif: voucher yang sudah terbit tetap sah
            // sampai expires_at meski periode deal sudah berakhir / deal dinonaktifkan.
            ->where('daily_deals.merchant_id', $merchant->id)
            ->orderBy('daily_deal_redemptions.expires_at')
            ->orderBy('daily_deal_redemptions.id')
            ->with(['dailyDeal.merchant'])
            ->first();
    }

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

    public function applyAutoDealToReceipt(
        DailyDealRedemption $voucher,
        ReceiptTransaction $receipt,
        Merchant $merchant,
        UserPublic $consumer
    ): bool {
        $offerMerchantId = optional($voucher->dailyDeal)->merchant_id;

        if ((int) $offerMerchantId !== (int) $merchant->id) {
            $this->recordLog(null, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'invalid_merchant', $receipt->id, $voucher);

            return false;
        }

        if ($voucher->expires_at && now()->gt($voucher->expires_at)) {
            $this->recordLog(null, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'expired', $receipt->id, $voucher);

            return false;
        }

        if ($voucher->status !== DailyDealRedemption::STATUS_ACTIVE) {
            $this->recordLog(null, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'inactive', $receipt->id, $voucher);

            return false;
        }

        $updated = DailyDealRedemption::whereKey($voucher->id)
            ->where('status', DailyDealRedemption::STATUS_ACTIVE)
            ->update([
                'status' => DailyDealRedemption::STATUS_USED,
                'used_at' => now(),
                'used_merchant_id' => $merchant->id,
            ]);

        if (! $updated) {
            $this->recordLog(null, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'used', $receipt->id, $voucher);

            return false;
        }

        $this->recordLog(null, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'valid', $receipt->id, $voucher);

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
        if ($receipt->daily_deal_redemption_id) {
            $deal = DailyDealRedemption::find($receipt->daily_deal_redemption_id);

            if ($deal) {
                $updated = DailyDealRedemption::whereKey($deal->id)
                    ->where('status', DailyDealRedemption::STATUS_USED)
                    ->update([
                        'status' => DailyDealRedemption::STATUS_ACTIVE,
                        'used_at' => null,
                        'used_merchant_id' => null,
                    ]);

                if ($updated) {
                    $this->recordLog(null, self::MODE_AUTO_RECEIPT, $merchant, $consumer, 'reverted', $receipt->id, $deal);
                }
            }
        }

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

    private function rewardPayload(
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
            'voucher_type' => self::TYPE_REWARD,
            'source' => self::TYPE_REWARD,
            'message' => $message,
        ];
    }

    private function dailyDealPayload(
        ?DailyDealRedemption $voucher,
        ?Merchant $merchant,
        bool $isValid,
        string $kodeVoucher,
        string $message
    ): array {
        $offer = $voucher?->dailyDeal;
        $offerMerchant = $offer?->merchant;

        return [
            'voucher_name' => $offer?->title ?? '-',
            'merchant_name' => $merchant?->title ?? $offerMerchant?->title ?? '-',
            'expired_at' => $voucher?->expires_at
                ? $voucher->expires_at->format('d F Y H:i')
                : '-',
            'voucher_code' => $kodeVoucher,
            'user_name' => optional($voucher?->userPublic)->name ?? '-',
            'is_valid' => $isValid,
            'voucher_type' => self::TYPE_DAILY_DEAL,
            'source' => self::TYPE_DAILY_DEAL,
            'message' => $message,
        ];
    }

    private function recordLog(
        ?RewardClaim $voucher,
        string $mode,
        ?Merchant $merchant,
        ?UserPublic $consumer,
        string $status,
        ?int $receiptTransactionId = null,
        ?DailyDealRedemption $dealVoucher = null
    ): void {
        VoucherScanLog::create([
            'reward_claim_id' => $voucher?->id,
            'daily_deal_redemption_id' => $dealVoucher?->id,
            'receipt_transaction_id' => $receiptTransactionId,
            'scanned_by_merchant_id' => in_array($mode, [self::MODE_CASHIER, self::MODE_AUTO_RECEIPT], true) ? $merchant?->id : null,
            'scanned_by_user_id' => in_array($mode, [self::MODE_CONSUMER_SELF, self::MODE_AUTO_RECEIPT], true) ? $consumer?->id : null,
            'scan_mode' => $mode,
            'result_status' => $status,
            'scan_time' => now(),
        ]);
    }
}
