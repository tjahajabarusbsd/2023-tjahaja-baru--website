<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

class BprSetting extends Model
{
    use CrudTrait;

    protected $fillable = [
        'max_monthly_applications',
        'updated_by',
    ];

    protected $casts = [
        'max_monthly_applications' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (BprSetting $setting) {
            if (backpack_auth()->check()) {
                $setting->updated_by = backpack_auth()->user()->id;
            }
        });
    }

    /** Batas jumlah pengajuan baru per pengguna per bulan (dapat diubah admin). */
    public static function maxMonthlyApplications(): int
    {
        $value = static::query()->orderBy('id')->value('max_monthly_applications');

        return max(1, (int) ($value ?? 3));
    }
}
