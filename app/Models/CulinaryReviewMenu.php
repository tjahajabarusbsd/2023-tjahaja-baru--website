<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris menu di dalam ulasan (maks. 5 per struk).
 * `menu_item_id` null bila menu diketik manual / belum terverifikasi.
 */
class CulinaryReviewMenu extends Model
{
    use CrudTrait;

    protected $fillable = [
        'review_id',
        'menu_item_id',
        'menu_name',
        'menu_name_key',
        'price',
        'rating',
        'photo_path',
        'price_changed',
        'points',
    ];

    protected $casts = [
        'price' => 'integer',
        'rating' => 'integer',
        'price_changed' => 'boolean',
        'points' => 'integer',
    ];

    public function review()
    {
        return $this->belongsTo(CulinaryReview::class, 'review_id');
    }

    public function menuItem()
    {
        return $this->belongsTo(CulinaryMenuItem::class, 'menu_item_id');
    }

    protected static function booted(): void
    {
        static::saving(function (CulinaryReviewMenu $row) {
            if (blank($row->menu_name_key) && filled($row->menu_name)) {
                $row->menu_name_key = CulinaryMenuItem::normalizeName($row->menu_name);
            }
        });
    }
}
