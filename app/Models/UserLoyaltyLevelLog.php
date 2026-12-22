<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserLoyaltyLevelLog extends Model
{
    protected $fillable = [
        'user_public_id',
        'from_level',
        'to_level',
        'reason',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }
}
