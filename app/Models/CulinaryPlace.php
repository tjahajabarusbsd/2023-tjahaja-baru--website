<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tempat kuliner (rumah makan, kafe, warkop, dst).
 *
 * Sumber data:
 * - `admin` : diisi Tim Konten lewat panel admin.
 * - `user`  : diusulkan pengguna, `is_verified = false` sampai admin menyetujui.
 *
 * `rating_*` dan `review_count` adalah cache agregat dari ulasan berstatus
 * approved; dihitung ulang oleh service saat ulasan dimoderasi.
 */
class CulinaryPlace extends Model
{
    use CrudTrait;

    protected $fillable = [
        'merchant_id',
        'name',
        'type',
        'address',
        'kota',
        'latitude',
        'longitude',
        'maps_url',
        'map_ref',
        'phone',
        'opening_hours',
        'price_level',
        'is_active',
        'is_verified',
        'source',
        'created_by_user_id',
        'rating_design',
        'rating_service',
        'rating_price',
        'rating_avg',
        'review_count',
        'menu_count',
        'last_review_at',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'opening_hours' => 'array',
        'price_level' => 'integer',
        'is_active' => 'boolean',
        'is_verified' => 'boolean',
        'rating_design' => 'float',
        'rating_service' => 'float',
        'rating_price' => 'float',
        'rating_avg' => 'float',
        'review_count' => 'integer',
        'menu_count' => 'integer',
        'last_review_at' => 'datetime',
    ];

    public function merchant()
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }

    public function creator()
    {
        return $this->belongsTo(UserPublic::class, 'created_by_user_id');
    }

    public function menus()
    {
        return $this->hasMany(CulinaryMenuItem::class, 'place_id');
    }

    public function reviews()
    {
        return $this->hasMany(CulinaryReview::class, 'place_id');
    }

    /** Tempat aktif (belum tentu terverifikasi). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Tempat yang boleh tampil di daftar publik. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('is_verified', true);
    }

    public function typeLabel(): string
    {
        return config('culinary.types')[$this->type]
            ?? ucfirst(str_replace('_', ' ', (string) $this->type));
    }

    /** Inisial dua huruf untuk avatar kartu, mis. "Kinol" -> "KI", "RM Padang" -> "RP". */
    public function initial(): string
    {
        $clean = preg_replace('/[^\p{L}\p{N} ]+/u', '', (string) $this->name);
        $words = preg_split('/\s+/u', trim((string) $clean)) ?: [];
        $words = array_values(array_filter($words));

        if (count($words) === 1) {
            return mb_strtoupper(mb_substr($words[0], 0, 2)) ?: '?';
        }

        $initial = implode('', array_map(fn ($word) => mb_substr($word, 0, 1), $words));

        return mb_strtoupper(mb_substr($initial, 0, 2)) ?: '?';
    }

    /**
     * Link peta yang bisa langsung dibuka di Google Maps.
     * Tanpa API key: memakai query koordinat, bukan Places API.
     */
    public static function mapsUrlFor(?float $lat, ?float $lng): ?string
    {
        if ($lat === null || $lng === null) {
            return null;
        }

        return sprintf(
            'https://www.google.com/maps/search/?api=1&query=%s,%s',
            rtrim(rtrim(number_format($lat, 7, '.', ''), '0'), '.'),
            rtrim(rtrim(number_format($lng, 7, '.', ''), '0'), '.')
        );
    }

    public function isGroupPartner(): bool
    {
        return $this->merchant_id !== null;
    }

    /** Warna kartu dari palet, stabil per tempat. */
    public function color(): string
    {
        $colors = config('culinary.colors', []);

        if (empty($colors)) {
            return '#5B6878';
        }

        return $colors[($this->id - 1) % count($colors)];
    }

    /** Hitung ulang cache aspek & jumlah ulasan dari ulasan approved. */
    public function refreshRatings(): void
    {
        $reviews = $this->reviews()->where('status', 'approved')->get();

        $aspect = function (string $key) use ($reviews) {
            $values = $reviews
                ->map(fn (CulinaryReview $review) => (int) (($review->place_ratings ?? [])[$key] ?? 0))
                ->filter();

            return $values->isNotEmpty() ? round($values->avg(), 2) : null;
        };

        $design = $aspect('design');
        $service = $aspect('service');
        $price = $aspect('price');
        $available = array_values(array_filter([$design, $service, $price], fn ($v) => $v !== null));

        $this->forceFill([
            'rating_design' => $design,
            'rating_service' => $service,
            'rating_price' => $price,
            'rating_avg' => $available ? round(array_sum($available) / count($available), 2) : 0,
            'review_count' => $reviews->count(),
            'last_review_at' => $reviews->max('created_at'),
        ])->saveQuietly();
    }

    public function refreshMenuCount(): void
    {
        $this->forceFill([
            'menu_count' => $this->menus()->where('is_active', true)->count(),
        ])->saveQuietly();
    }

    protected static function booted(): void
    {
        static::saving(function (CulinaryPlace $place) {
            if ($place->latitude !== null && $place->longitude !== null && blank($place->maps_url)) {
                $place->maps_url = self::mapsUrlFor((float) $place->latitude, (float) $place->longitude);
            }
        });
    }
}
