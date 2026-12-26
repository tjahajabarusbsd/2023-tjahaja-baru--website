<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManagerStatic as Image;
use Cviebrock\EloquentSluggable\Sluggable;
use Cviebrock\EloquentSluggable\SluggableScopeHelpers;
use Cocur\Slugify\Slugify;

class Promo extends Model
{
    use CrudTrait;
    use Sluggable, SluggableScopeHelpers;

    /*
    |--------------------------------------------------------------------------
    | GLOBAL VARIABLES
    |--------------------------------------------------------------------------
    */

    protected $table = 'promos';
    // protected $primaryKey = 'id';
    // public $timestamps = false;
    protected $guarded = ['id'];
    // protected $fillable = [];
    // protected $hidden = [];
    // protected $dates = [];

    /*
    |--------------------------------------------------------------------------
    | FUNCTIONS
    |--------------------------------------------------------------------------
    */

    public function sluggable(): array
    {
        return [
            'uri' => [
                'source' => ['name'],
            ],
        ];
    }

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */

    public function merchant()
    {
        return $this->belongsTo(Merchant::class);
    }

    public function qrcodes()
    {
        return $this->hasMany(Qrcode::class);
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeShowOnPc($query)
    {
        return $query->where('show_on_pc', true);
    }

    // promo yang sedang berjalan: start_date <= sekarang <= end_date (kosong = tidak dibatasi)
    public function scopeRunning($query)
    {
        $now = now();

        return $query
            ->where(fn($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->where(fn($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now));
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | MUTATORS
    |--------------------------------------------------------------------------
    */

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($obj) {
            if ($obj->image) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $obj->image));
            }
        });
    }

    public function setImageAttribute($value)
    {
        $attribute_name = "image";
        $disk = "uploads";
        $destination_path = "promo/thumbnail";

        $this->storeImage($value, $attribute_name, $disk, $destination_path, $fileName = null);
    }

    public function storeImage($value, $attribute_name, $disk, $destination_path, $fileName = null)
    {
        // if the image was erased
        if ($value == null) {
            // delete the image from disk
            $previousImagePath = Str::replaceFirst('uploads/', '', $this->{$attribute_name});

            if ($previousImagePath && Storage::disk($disk)->exists($previousImagePath)) {
                Storage::disk($disk)->delete($previousImagePath);
            }

            // set null in the database column
            $this->attributes[$attribute_name] = null;
        }

        // if a base64 was sent, store it in the db
        if (Str::startsWith($value, 'data:image')) {
            // 0. Make the image
            $image = Image::make($value)->resize(1080, null, function ($constraint) {
                $constraint->aspectRatio(); // tinggi mengikuti, rasio 4:5 tetap
                $constraint->upsize();      // gambar kecil tidak diperbesar
            });

            // 1. Generate a filename with original extension.
            $extension = explode('/', explode(':', substr($value, 0, strpos($value, ';')))[1])[1];
            $filename = md5($value . time()) . '.' . $extension;

            // 2. Store the image on disk.
            // Storage::disk($disk)->put($destination_path . '/' . $filename, $image->stream());
            Storage::disk($disk)->put($destination_path . '/' . $filename, $image->stream(null, 85));

            // 3. Delete the previous image, if there was one.
            $previousImagePath = Str::replaceFirst('uploads/', '', $this->{$attribute_name});

            if ($previousImagePath && Storage::disk($disk)->exists($previousImagePath)) {
                Storage::disk($disk)->delete($previousImagePath);
            }

            // 4. Save the public path to the database
            // but first, remove "public/" from the path, since we're pointing to it
            // from the root folder; that way, what gets saved in the db
            // is the public URL (everything that comes after the domain name)
            $public_destination_path = Str::replaceFirst('public/', '', $destination_path);

            $this->attributes[$attribute_name] = $disk . '/' . $public_destination_path . '/' . $filename;
        }
    }
}
