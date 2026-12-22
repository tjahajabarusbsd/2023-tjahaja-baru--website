<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointTransaction extends Model
{
    protected $fillable = [
        'user_public_id',
        'type',
        'status',
        'points',
        'remaining_points',
        'rule_key',
        'source_type',
        'source_id',
        'merchant_id',
        'idempotency_key',
        'count_toward_cap',
        'expires_at',
        'note',
    ];

    protected $casts = [
        'points' => 'integer',
        'remaining_points' => 'integer',
        'count_toward_cap' => 'boolean',
        'expires_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function merchant()
    {
        return $this->belongsTo(Merchant::class);
    }

    public function source()
    {
        return $this->morphTo();
    }
}
