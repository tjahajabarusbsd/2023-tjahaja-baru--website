<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManagerStatic as Image;

class Reward extends Model
{
    use CrudTrait;
    use HasFactory;
    protected $fillable = [
        'merchant_id',
        'title',
        'image',
        'point',
        'quantity',
        'max_per_user',
        'discount_type',
        'discount_value',
        'masa_berlaku_mulai',
        'masa_berlaku_selesai',
        'aktif',
        'type',
        'kind',
        'deskripsi',
        'terms_conditions',
    ];

    protected $casts = [
        'masa_berlaku_selesai' => 'datetime',
        'max_per_user' => 'integer',
    ];

    const KIND_HADIAH = 'hadiah';
    const KIND_DISKON = 'diskon';

    public const KINDS = [
        self::KIND_HADIAH => 'Hadiah Langsung',
        self::KIND_DISKON => 'Diskon',
    ];

    public function isDiscount()
    {
        return $this->kind === self::KIND_DISKON;
    }

    const TYPE_VOUCHER = 'voucher';
    const TYPE_PHYSICAL = 'physical';

    // accessor cepat
    public function isVoucher()
    {
        return $this->type === self::TYPE_VOUCHER;
    }

    public function isPhysical()
    {
        return $this->type === self::TYPE_PHYSICAL;
    }

    public const TYPES = [
        'public' => 'Voucher Publik (ditukar sendiri oleh konsumen)',
        'loyalty' => 'Voucher Loyalty (otomatis saat naik level)',
    ];

    public const DISCOUNT_TYPES = [
        'percentage' => 'Persentase (%)',
        'amount' => 'Nominal (Rp)',
    ];

    public function merchant()
    {
        return $this->belongsTo(Merchant::class);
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

    public function setImageAttribute($value)
    {
        $attribute_name = "image";
        $disk = "uploads";
        $destination_path = "rewards/thumbnail";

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
            $image = Image::make($value);

            // 1. Generate a filename with original extension.
            $extension = explode('/', explode(':', substr($value, 0, strpos($value, ';')))[1])[1];
            $filename = md5($value . time()) . '.' . $extension;

            // 2. Store the image on disk.
            Storage::disk($disk)->put($destination_path . '/' . $filename, $image->stream());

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
