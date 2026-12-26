<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as Image;

class UserPublicProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_public_id',
        'tgl_lahir',
        'alamat',
        'jenis_kelamin',
        'identity_status',
        'identity_verified_at',
        'identity_consent_at',
        'total_points',
        'foto_profil',
        'foto_ktp',
        'foto_kk',
    ];

    protected $casts = [
        'identity_verified_at' => 'datetime',
        'identity_consent_at' => 'datetime',
    ];

    public function userPublic()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($obj) {
            if ($obj->foto_profil) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $obj->foto_profil));
            }
        });
    }

    public function setFotoProfilAttribute($value)
    {
        $attribute_name = "foto_profil";
        $disk = "uploads";
        $destination_path = "users/foto_profil/thumbnail";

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
            // Intervention Image versi ini tidak selalu bisa membaca data URI
            // mentah; decode dulu menjadi binary sebelum diproses.
            $base64Payload = explode(',', $value, 2)[1] ?? '';
            $binary = base64_decode($base64Payload, true);

            if ($binary === false) {
                return;
            }

            // 0. Make the image
            $image = Image::make($binary);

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
