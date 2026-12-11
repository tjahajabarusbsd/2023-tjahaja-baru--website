<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * Menu milik satu tempat kuliner.
 *
 * `price` = harga terverifikasi terbaru dari struk yang sudah disetujui.
 * `name_key` = nama ternormalisasi untuk mencegah menu ganda dan
 * mengelompokkan menu yang sama untuk peringkat.
 */
class CulinaryMenuItem extends Model
{
    use CrudTrait;

    protected $fillable = [
        'place_id',
        'name',
        'name_key',
        'price',
        'price_verified_at',
        'rating_avg',
        'review_count',
        'photo_path',
        'is_active',
        'is_verified',
    ];

    protected $casts = [
        'price' => 'integer',
        'price_verified_at' => 'datetime',
        'rating_avg' => 'float',
        'review_count' => 'integer',
        'is_active' => 'boolean',
        'is_verified' => 'boolean',
    ];

    public function place()
    {
        return $this->belongsTo(CulinaryPlace::class, 'place_id');
    }

    /** Normalisasi nama menu: huruf kecil, tanpa tanda baca, spasi rapi. */
    public static function normalizeName(string $name): string
    {
        $key = mb_strtolower(trim($name));
        $key = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $key) ?? $key;
        $key = preg_replace('/\s+/u', ' ', $key) ?? $key;

        return trim($key);
    }

    /** Isi name_key otomatis dari name bila belum diisi. */
    protected static function booted(): void
    {
        static::saving(function (CulinaryMenuItem $item) {
            if (blank($item->name_key) && filled($item->name)) {
                $item->name_key = self::normalizeName($item->name);
            }
        });
    }
}
