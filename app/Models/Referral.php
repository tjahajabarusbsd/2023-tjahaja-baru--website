<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    public const TYPE_ACCOUNT = 'account';
    public const TYPE_STU = 'stu';

    public const STATUS_PENDING = 'pending';
    public const STATUS_QUALIFIED = 'qualified';
    public const STATUS_REWARDED = 'rewarded';
    public const STATUS_VOID = 'void';

    protected $fillable = [
        'referrer_id',
        'referee_id',
        'code',
        'type',
        'status',
        'qualified_at',
        'rewarded_at',
    ];

    protected $casts = [
        'qualified_at' => 'datetime',
        'rewarded_at' => 'datetime',
    ];

    public function referrer()
    {
        return $this->belongsTo(UserPublic::class, 'referrer_id');
    }

    public function referee()
    {
        return $this->belongsTo(UserPublic::class, 'referee_id');
    }
}
