<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AccessoryOrder extends Model
{
    use HasFactory;
    use CrudTrait;

    /** Nilai sah kolom status beserta label yang dipakai PWA & admin. */
    public const STATUS = [
        'pending' => 'Menunggu verifikasi',
        'confirmed' => 'Dikonfirmasi',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    /** Warna chip status di PWA. */
    public const STATUS_TONE = [
        'pending' => 'amber',
        'confirmed' => 'blue',
        'completed' => 'green',
        'cancelled' => 'red',
    ];

    protected $fillable = [
        'order_no',
        'user_public_id',
        'accessory_id',
        'qty',
        'unit_price',
        'total_price',
        'note',
        'status',
        'catatan_admin',
        'cancel_reason',
        'cancelled_at',
        'completed_at',
        'stok_dipotong',
        'poin',
        'poin_diberikan',
        'poin_diberikan_at',
    ];

    protected $casts = [
        'qty' => 'integer',
        'unit_price' => 'integer',
        'total_price' => 'integer',
        'stok_dipotong' => 'boolean',
        'poin' => 'integer',
        'poin_diberikan' => 'boolean',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'poin_diberikan_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function accessory()
    {
        return $this->belongsTo(Accessory::class);
    }
}
