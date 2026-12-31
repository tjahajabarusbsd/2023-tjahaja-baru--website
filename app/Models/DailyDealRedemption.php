<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * Voucher hasil tukar Point dari Deal Hari Ini.
 *
 * Terpisah dari RewardClaim (katalog Reward), tetapi memakai mesin voucher
 * yang sama: kode dipindai kasir / auto-use saat QR Code Struk.
 */
class DailyDealRedemption extends Model
{
    use CrudTrait;

    public const STATUS_ACTIVE = 'aktif';
    public const STATUS_USED = 'terpakai';
    public const STATUS_EXPIRED = 'kedaluwarsa';

    public const STATUS = [
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_USED => 'Terpakai',
        self::STATUS_EXPIRED => 'Kedaluwarsa',
    ];

    protected $fillable = [
        'daily_deal_id',
        'user_profile_id',
        'user_public_id',
        'deal_date',
        'kode_voucher',
        'status',
        'point_used',
        'point_transaction_id',
        'expires_at',
        'used_at',
        'used_merchant_id',
        'source',
    ];

    protected $casts = [
        'deal_date' => 'date',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'point_used' => 'integer',
    ];

    public function dailyDeal()
    {
        return $this->belongsTo(DailyDeal::class);
    }

    public function userProfile()
    {
        return $this->belongsTo(UserPublicProfile::class, 'user_profile_id');
    }

    public function userPublic()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function pointTransaction()
    {
        return $this->belongsTo(PointTransaction::class);
    }

    public function usedMerchant()
    {
        return $this->belongsTo(Merchant::class, 'used_merchant_id');
    }

    public function scanLogs()
    {
        return $this->hasMany(VoucherScanLog::class, 'daily_deal_redemption_id');
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === self::STATUS_ACTIVE && $this->expires_at && $this->expires_at->isPast()) {
            return 'kedaluwarsa';
        }

        return $this->status;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || ($this->status === self::STATUS_ACTIVE && $this->expires_at && $this->expires_at->isPast());
    }
}
