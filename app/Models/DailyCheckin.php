<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyCheckin extends Model
{
    protected $fillable = [
        'user_public_id',
        'checkin_date',
        'points',
        'point_transaction_id',
    ];

    protected $casts = [
        'checkin_date' => 'date',
        'points' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function pointTransaction()
    {
        return $this->belongsTo(PointTransaction::class);
    }
}
