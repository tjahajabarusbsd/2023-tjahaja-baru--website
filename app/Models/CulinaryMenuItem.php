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

    /** Hitung ulang peringkat menu dari ulasan approved. */
    public function refreshRatings(): void
    {
        $rows = CulinaryReviewMenu::query()
            ->where('menu_item_id', $this->id)
            ->whereHas('review', fn ($query) => $query->where('status', 'approved'))
            ->get();

        $this->forceFill([
            'rating_avg' => $rows->isNotEmpty() ? round($rows->avg('rating'), 2) : 0,
            'review_count' => $rows->count(),
        ])->saveQuietly();
    }

    /** Isi name_key otomatis dari name bila belum diisi. */
    protected static function booted(): void
    {
        static::saving(function (CulinaryMenuItem $item) {
            if (blank($item->name_key) && filled($item->name)) {
                $item->name_key = self::normalizeName($item->name);
            }
        });

        // Jumlah menu di tempat selalu mengikuti isi katalog.
        static::saved(fn (CulinaryMenuItem $item) => $item->place?->refreshMenuCount());
        static::deleted(fn (CulinaryMenuItem $item) => $item->place?->refreshMenuCount());
    }
}
