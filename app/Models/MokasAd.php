<?php

namespace App\Models;

use App\Services\MokasAdPointService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Iklan motor bekas dari pengguna (form "Pasang iklan motor bekas").
 * Status: pending -> sukses / gagal. Reward 1.000 Point diberikan saat
 * status menjadi sukses DAN penjual meminta taksiran/tukar tambah dealer.
 */
class MokasAd extends Model
{
    use CrudTrait;

    public const STATUS = [
        'pending' => 'Pending',
        'gagal' => 'Gagal',
        'sukses' => 'Sukses',
    ];

    /** Slot foto sesuai form; minimal 3 harus terisi. */
    public const SLOT_FOTO = [
        'depan',
        'samping_kiri',
        'samping_kanan',
        'belakang',
        'odometer',
        'mesin',
    ];

    protected $fillable = [
        'ad_no',
        'user_public_id',
        'mokas_listing_id',
        'merek_tipe',
        'tahun',
        'km',
        'pajak_stnk',
        'harga',
        'lokasi',
        'bpkb_nama_sendiri',
        'minta_taksiran',
        'blur_plat',
        'foto',
        'setuju_kepemilikan',
        'setuju_data',
        'setuju_tanggung_jawab',
        'setuju_tanpa_dp',
        'status',
        'catatan_admin',
        'poin_diberikan',
        'poin_diberikan_at',
    ];

    protected $casts = [
        'mokas_listing_id' => 'integer',
        'tahun' => 'integer',
        'km' => 'integer',
        'harga' => 'integer',
        'pajak_stnk' => 'date',
        'foto' => 'array',
        'bpkb_nama_sendiri' => 'boolean',
        'minta_taksiran' => 'boolean',
        'blur_plat' => 'boolean',
        'setuju_kepemilikan' => 'boolean',
        'setuju_data' => 'boolean',
        'setuju_tanggung_jawab' => 'boolean',
        'setuju_tanpa_dp' => 'boolean',
        'poin_diberikan' => 'boolean',
        'poin_diberikan_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    /** Unit di sistem penjualan (mokas_listings) yang dipasangkan admin. */
    public function listing()
    {
        return $this->belongsTo(MokasListing::class, 'mokas_listing_id');
    }

    public function fotoUrl(string $slot): ?string
    {
        $path = $this->foto[$slot] ?? null;

        return $path ? asset($path) : null;
    }

    public static function booted(): void
    {
        static::deleting(function (MokasAd $ad) {
            foreach (self::SLOT_FOTO as $slot) {
                $path = $ad->foto[$slot] ?? null;

                if ($path) {
                    Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $path));
                }
            }
        });

        // Reward Point saat admin mengubah status menjadi sukses.
        static::updated(function (MokasAd $ad) {
            if ($ad->wasChanged('status')) {
                app(MokasAdPointService::class)->awardIfEligible($ad);
            }
        });
    }
}
