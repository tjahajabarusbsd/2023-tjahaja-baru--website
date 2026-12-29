<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan perubahan password akun merchant (tanpa menyimpan password).
 */
class MerchantPasswordLog extends Model
{
    use CrudTrait;

    protected $table = 'merchant_password_logs';

    protected $fillable = [
        'user_id',
        'merchant_id',
        'changed_at',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(\App\User::class, 'user_id');
    }

    public function merchant()
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }
}
