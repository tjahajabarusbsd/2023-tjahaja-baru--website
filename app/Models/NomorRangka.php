<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use App\Services\Identity\IdentityDocumentService;
use Illuminate\Database\Eloquent\Model;

class NomorRangka extends Model
{
    use CrudTrait;
    protected $table = 'nomor_rangkas';
    protected $fillable = [
        'nomor_rangka',
        'phone_number',
        'user_public_id',
        'ktp',
        'kk',
        'nama_model',
        'warna',
        'tahun',
        'pajak_stnk',
        'servis_gratis_kuota',
        'servis_gratis_terpakai',
        'nomor_plat',
        'status_verifikasi'
    ];

    protected $casts = [
        'tahun' => 'integer',
        'pajak_stnk' => 'date',
        'servis_gratis_kuota' => 'integer',
        'servis_gratis_terpakai' => 'integer',
    ];

    // public function user()
    // {
    //     return $this->belongsTo(User::class);
    // }

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }
    public static function boot()
    {
        parent::boot();

        static::deleting(function ($obj) {
            $documents = app(IdentityDocumentService::class);
            $documents->deleteDocument($obj->ktp);
            $documents->deleteDocument($obj->kk);
        });
    }

    /**
     * Foto KTP disimpan di disk privat (bukan lagi public/uploads) supaya
     * tidak bisa dibuka lewat URL. Admin membacanya lewat rute ber-permission.
     */
    public function setKtpAttribute($value)
    {
        $this->attributes['ktp'] = app(IdentityDocumentService::class)
            ->syncMotorDocument($value, 'ktp', $this->attributes['ktp'] ?? null);
    }

    public function setKkAttribute($value)
    {
        $this->attributes['kk'] = app(IdentityDocumentService::class)
            ->syncMotorDocument($value, 'kk', $this->attributes['kk'] ?? null);
    }
}