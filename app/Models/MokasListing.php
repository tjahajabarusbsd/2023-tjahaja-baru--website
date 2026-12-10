<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as Image;

/**
 * Harga & info tambahan per unit motor bekas. Data unitnya sendiri tetap
 * berasal dari API database penjualan (lihat MokasService); tabel ini hanya
 * menyimpan apa yang tidak dikirim sumber: harga jual, DP, kondisi, dst.
 */
class MokasListing extends Model
{
    use HasFactory;
    use CrudTrait;

    protected $fillable = [
        'external_id',
        'brand',
        'nama',
        'tahun',
        'km',
        'gambar',
        'harga',
        'harga_dp',
        'kondisi',
        'deskripsi',
        'is_published',
        'tersedia',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'tahun' => 'integer',
        'km' => 'integer',
        'harga' => 'integer',
        'harga_dp' => 'integer',
        'is_published' => 'boolean',
        'tersedia' => 'boolean',
    ];

    public static function booted(): void
    {
        // Payload /mokas di-cache; setiap perubahan harga/gambar harus langsung terlihat.
        static::saved(fn () => Cache::forget('mokas_list'));
        static::deleted(fn () => Cache::forget('mokas_list'));

        static::deleting(function ($obj) {
            if ($obj->gambar) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $obj->gambar));
            }
        });
    }

    /**
     * Simpan gambar unit dari field upload Backpack (base64).
     */
    public function setGambarAttribute($value)
    {
        $this->storeImage($value, 'gambar', 'uploads', 'mokas/thumbnail');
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
