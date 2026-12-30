<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ulasan kuliner berstruk.
 *
 * Alur: pending -> approved / rejected (oleh admin).
 * Point baru diberikan saat approved (lihat CulinaryReviewService::approve).
 * Foto struk disimpan di disk privat; foto makanan di disk uploads.
 */
class CulinaryReview extends Model
{
    use CrudTrait;

    public const STATUS = [
        'pending' => 'Menunggu pengecekan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
    ];

    public const RULE_KEY = 'culinary_review';

    protected $fillable = [
        'user_public_id',
        'place_id',
        'receipt_path',
        'receipt_hash',
        'receipt_date',
        'receipt_total',
        'receipt_merchant_name',
        'receipt_number',
        'receipt_phash',
        'place_ratings',
        'comment',
        'status',
        'reject_reason',
        'ocr_status',
        'ocr_data',
        'points_awarded',
        'points_awarded_at',
        'moderated_by',
        'moderated_at',
        'agreed_at',
        'terms_version',
    ];

    protected $casts = [
        'receipt_date' => 'date',
        'receipt_total' => 'integer',
        'place_ratings' => 'array',
        'ocr_data' => 'array',
        'points_awarded' => 'integer',
        'points_awarded_at' => 'datetime',
        'moderated_at' => 'datetime',
        'agreed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function place()
    {
        return $this->belongsTo(CulinaryPlace::class, 'place_id');
    }

    public function menus()
    {
        return $this->hasMany(CulinaryReviewMenu::class, 'review_id')->orderBy('id');
    }

    public function moderator()
    {
        return $this->belongsTo(\App\User::class, 'moderated_by');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /** Tiga aspek terisi semua (design, service, price > 0). */
    public function hasCompletePlaceRating(): bool
    {
        $ratings = $this->place_ratings ?: [];

        return count(array_filter([
            (int) ($ratings['design'] ?? 0),
            (int) ($ratings['service'] ?? 0),
            (int) ($ratings['price'] ?? 0),
        ])) === 3;
    }

    /**
     * Estimasi Point sesuai ketentuan prototipe:
     * 50 + 10 per menu tambahan + 10 per foto + 10 ulasan tempat lengkap.
     * Angka final tetap dihitung server saat approve.
     */
    public function pointEstimate(): int
    {
        $menus = $this->relationLoaded('menus') ? $this->menus : $this->menus()->get();
        $count = $menus->count();

        if ($count === 0) {
            return 0;
        }

        $cfg = config('culinary.points');
        $photos = $menus->filter(fn ($menu) => filled($menu->photo_path))->count();

        return (int) (
            $cfg['base']
            + $cfg['extra_menu'] * ($count - 1)
            + $cfg['photo'] * $photos
            + ($this->hasCompletePlaceRating() ? $cfg['place_review'] : 0)
        );
    }

    protected static function booted(): void
    {
        static::updated(function (CulinaryReview $review) {
            if ($review->wasChanged('status')) {
                app(\App\Services\CulinaryModerationService::class)->handle($review);
            }
        });

        static::deleting(function (CulinaryReview $review) {
            // Point yang sudah masuk dibatalkan lebih dulu (ulasan palsu dihapus).
            app(\App\Services\CulinaryModerationService::class)->reverseIfAwarded($review);

            if (filled($review->receipt_path)) {
                Storage::disk(config('culinary.receipt_disk', 'local'))->delete($review->receipt_path);
            }

            foreach ($review->menus()->whereNotNull('photo_path')->pluck('photo_path') as $path) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $path));
            }
        });
    }
}
