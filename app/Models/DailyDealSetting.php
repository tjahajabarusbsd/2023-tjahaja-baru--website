<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

class DailyDealSetting extends Model
{
    use CrudTrait;

    protected $fillable = [
        'display_limit',
        'updated_by',
    ];

    protected $casts = [
        'display_limit' => 'integer',
    ];

    protected static function booted()
    {
        static::saving(function (DailyDealSetting $setting) {
            if (backpack_auth()->check()) {
                $setting->updated_by = backpack_auth()->user()->id;
            }
        });
    }
}
