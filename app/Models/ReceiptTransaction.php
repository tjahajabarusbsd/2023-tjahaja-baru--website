<?php

namespace App\Models;

use App\User;
use Illuminate\Database\Eloquent\Model;

class ReceiptTransaction extends Model
{
    public const STATUS_WAITING = 'waiting';
    public const STATUS_SCANNED = 'scanned';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'merchant_id',
        'user_merchant_id',
        'user_public_id',
        'reward_claim_id',
        'daily_deal_redemption_id',
        'voucher_applied_at',
        'point_transaction_id',
        'kode_transaksi',
        'kode_struk',
        'qr_token',
        'total_belanja',
        'poin',
        'status',
        'qr_expires_at',
        'scanned_at',
        'confirmed_at',
        'confirmed_by',
        'reconciled_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'expired_at',
    ];

    protected $casts = [
        'total_belanja' => 'integer',
        'poin' => 'integer',
        'qr_expires_at' => 'datetime',
        'scanned_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'voucher_applied_at' => 'datetime',
        'reconciled_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'expired_at' => 'datetime',
    ];

    public function merchant()
    {
        return $this->belongsTo(Merchant::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'user_merchant_id');
    }

    public function consumer()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function pointTransaction()
    {
        return $this->belongsTo(PointTransaction::class);
    }

    public function rewardClaim()
    {
        return $this->belongsTo(RewardClaim::class);
    }

    public function dailyDealRedemption()
    {
        return $this->belongsTo(DailyDealRedemption::class);
    }
}
