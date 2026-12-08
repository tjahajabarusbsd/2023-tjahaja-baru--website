<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AccessoryOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_no',
        'user_public_id',
        'accessory_id',
        'qty',
        'unit_price',
        'total_price',
        'note',
        'status',
    ];

    protected $casts = [
        'qty' => 'integer',
        'unit_price' => 'integer',
        'total_price' => 'integer',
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
