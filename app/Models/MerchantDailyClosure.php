<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantDailyClosure extends Model
{
    protected $fillable = [
        'merchant_id',
        'report_date',
        'closed_by',
        'closed_at',
        'note',
        'summary',
    ];

    protected $casts = [
        'report_date' => 'date',
        'closed_at' => 'datetime',
        'summary' => 'array',
    ];

    public function merchant()
    {
        return $this->belongsTo(Merchant::class);
    }

    public function closedBy()
    {
        return $this->belongsTo(\App\User::class, 'closed_by');
    }
}
