<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserLoyaltyState extends Model
{
    protected $fillable = [
        'user_public_id',
        'level_slug',
        'achieved_at',
        'review_at',
        'warned_60_at',
        'warned_30_at',
        'points_12m',
        'transactions_12m',
        'ontime_services_12m',
    ];

    protected $casts = [
        'achieved_at' => 'datetime',
        'review_at' => 'datetime',
        'warned_60_at' => 'datetime',
        'warned_30_at' => 'datetime',
        'points_12m' => 'integer',
        'transactions_12m' => 'integer',
        'ontime_services_12m' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function logs()
    {
        return $this->hasMany(UserLoyaltyLevelLog::class, 'user_public_id', 'user_public_id');
    }
}
