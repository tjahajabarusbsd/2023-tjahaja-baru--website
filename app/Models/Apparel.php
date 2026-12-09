<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as Image;

class Apparel extends Model
{
    use HasFactory;
    use CrudTrait;

    protected $fillable = [
        'apparel_category_id',
        'name',
        'price',
        'stock',
        'description',
        'image',
        'is_active',
    ];

    protected $casts = [
        'price' => 'integer',
        'stock' => 'integer',
        'is_active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(ApparelCategory::class, 'apparel_category_id');
    }

    public function orders()
    {
        return $this->hasMany(ApparelOrder::class);
    }

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($obj) {
            if ($obj->image) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $obj->image));
            }
        });
    }

    /**
     * Simpan gambar apparel dari field upload Backpack (base64).
     */
    public function setImageAttribute($value)
    {
        $this->storeImage($value, 'image', 'uploads', 'apparel/thumbnail');
    }

    private function storeImage($value, string $attribute_name, string $disk, string $destination_path): void
    {
        if ($value == null) {
            if ($this->{$attribute_name}) {
                Storage::disk($disk)->delete(Str::replaceFirst('uploads/', '', $this->{$attribute_name}));
            }

            $this->attributes[$attribute_name] = null;
            return;
        }

        if (!Str::startsWith($value, 'data:image')) {
            return;
        }

        $binary = base64_decode(explode(',', $value, 2)[1] ?? '', true);

        if ($binary === false) {
            return;
        }

        $image = Image::make($binary);
        $extension = explode('/', explode(':', substr($value, 0, strpos($value, ';')))[1])[1];
        $filename = md5($value . time()) . '.' . $extension;

        Storage::disk($disk)->put($destination_path . '/' . $filename, $image->stream());

        if ($this->{$attribute_name}) {
            Storage::disk($disk)->delete(Str::replaceFirst('uploads/', '', $this->{$attribute_name}));
        }

        $this->attributes[$attribute_name] = $disk . '/' . $destination_path . '/' . $filename;
    }
}
