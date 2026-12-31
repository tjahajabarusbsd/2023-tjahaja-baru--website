<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as Image;

class DailyDeal extends Model
{
    use CrudTrait;

    public const AUDIENCE_UMUM = 'umum';
    public const AUDIENCE_SILVER = 'khusus_silver';

    public const AUDIENCES = [
        self::AUDIENCE_UMUM => 'Umum',
        self::AUDIENCE_SILVER => 'Khusus Silver (Silver ke atas)',
    ];

    public const MIN_LEVELS = [
        'silver' => 'Silver ke atas',
        'gold' => 'Gold ke atas',
        'platinum' => 'Platinum ke atas',
    ];

    protected $fillable = [
        'title',
        'description',
        'discount_text',
        'terms',
        'image',
        'merchant_id',
        'audience',
        'point_cost',
        'min_level',
        'daily_quota',
        'max_per_user_per_day',
        'start_date',
        'end_date',
        'aktif',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'aktif' => 'boolean',
        'sort_order' => 'integer',
        'point_cost' => 'integer',
        'daily_quota' => 'integer',
        'max_per_user_per_day' => 'integer',
    ];

    public function getMinLevelLabelAttribute(): ?string
    {
        if (! $this->min_level) {
            return null;
        }

        return self::MIN_LEVELS[$this->min_level] ?? ucfirst((string) $this->min_level) . ' ke atas';
    }

    public function merchant()
    {
        return $this->belongsTo(Merchant::class);
    }

    protected static function booted()
    {
        static::saving(function (DailyDeal $deal) {
            if (backpack_auth()->check()) {
                $userId = backpack_auth()->user()->id;

                if (! $deal->exists || ! $deal->created_by) {
                    $deal->created_by = $deal->created_by ?: $userId;
                }

                $deal->updated_by = $userId;
            }
        });

        static::deleting(function (DailyDeal $deal) {
            if ($deal->image) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $deal->image));
            }
        });
    }

    public function setImageAttribute($value): void
    {
        $attributeName = 'image';
        $disk = 'uploads';
        $destinationPath = 'daily-deals/thumbnail';

        if ($value == null) {
            $previous = Str::replaceFirst('uploads/', '', (string) $this->{$attributeName});
            if ($previous && Storage::disk($disk)->exists($previous)) {
                Storage::disk($disk)->delete($previous);
            }
            $this->attributes[$attributeName] = null;

            return;
        }

        if (Str::startsWith($value, 'data:image')) {
            $image = Image::make($value);
            $extension = explode('/', explode(':', substr($value, 0, strpos($value, ';')))[1])[1];
            $filename = md5($value . time()) . '.' . $extension;
            Storage::disk($disk)->put($destinationPath . '/' . $filename, $image->stream());

            $previous = Str::replaceFirst('uploads/', '', (string) $this->{$attributeName});
            if ($previous && Storage::disk($disk)->exists($previous)) {
                Storage::disk($disk)->delete($previous);
            }

            $this->attributes[$attributeName] = $disk . '/' . $destinationPath . '/' . $filename;

            return;
        }

        $this->attributes[$attributeName] = $value;
    }
}
