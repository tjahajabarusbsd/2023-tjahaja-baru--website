<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingService extends Model
{
    use CrudTrait;
    use HasFactory;

    /** Status yang dianggap booking masih aktif (mengunci pembuatan booking baru). */
    public const ACTIVE_STATUSES = ['pending', 'booking', 'confirmed', 'progress'];

    protected $fillable = [
        'user_id',
        'motor_id',
        'booking_id',
        'dealer_id',
        'menu_layanan',
        'permintaan_khusus',
        'tanggal',
        'jam',
        'status',
        'points_awarded_at',
        'completed_at',
        'service_schedule_id',
        'serialized_product_id',
        'external_status',
        'type',
        'visit_fee',
        'location_lat',
        'location_lng',
        'address',
        'address_note',
        'distance_km',
    ];

    protected $casts = [
        'service_schedule_id' => 'string',
        'serialized_product_id' => 'string',
        'visit_fee' => 'float',
        'location_lat' => 'float',
        'location_lng' => 'float',
        'distance_km' => 'float',
        'completed_at' => 'datetime',
        'points_awarded_at' => 'datetime',
    ];


    public function dealer()
    {
        return $this->belongsTo(Dealer::class, 'dealer_id');
    }

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_id');
    }

    public function motor()
    {
        return $this->belongsTo(NomorRangka::class, 'motor_id');
    }
}
