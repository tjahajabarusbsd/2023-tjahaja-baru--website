<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VoucherScanLog extends Model
{
    use CrudTrait;
    use HasFactory;

    protected $fillable = [
        'reward_claim_id',
        'daily_deal_redemption_id',
        'receipt_transaction_id',
        'scanned_by_merchant_id',
        'scanned_by_user_id',
        'scan_mode',
        'result_status',
        'scan_time',
    ];

    protected $casts = [
        'scan_time' => 'datetime',
    ];

    public function rewardClaim()
    {
        return $this->belongsTo(RewardClaim::class);
    }

    public function merchant()
    {
        return $this->belongsTo(Merchant::class, 'scanned_by_merchant_id');
    }

    public function receiptTransaction()
    {
        return $this->belongsTo(ReceiptTransaction::class);
    }

    public function dailyDealRedemption()
    {
        return $this->belongsTo(DailyDealRedemption::class);
    }
}
