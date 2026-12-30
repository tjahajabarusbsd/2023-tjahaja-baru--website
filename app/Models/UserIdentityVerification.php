<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;

class UserIdentityVerification extends Model
{
    use CrudTrait;
    public const STATUS = [
        'pending' => 'Menunggu verifikasi',
        'verified' => 'Terverifikasi',
        'rejected' => 'Ditolak',
    ];

    protected $fillable = [
        'user_public_id',
        'status',
        'nik',
        'nik_hash',
        'nama_ktp',
        'foto_ktp_path',
        'foto_selfie_path',
        'consent_at',
        'consent_version',
        'catatan_admin',
        'reviewed_by',
        'reviewed_at',
        'dokumen_dihapus_at',
    ];

    protected $casts = [
        'nik' => 'encrypted',
        'consent_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'dokumen_dihapus_at' => 'datetime',
    ];

    /** NIK & hash tidak pernah ikut serialisasi ke API. */
    protected $hidden = [
        'nik',
        'nik_hash',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Hash NIK untuk cek "satu NIK satu akun" tanpa menyimpan NIK polos. */
    public static function hashNik(string $nik): string
    {
        return hash('sha256', preg_replace('/\D/', '', $nik));
    }

    /** NIK bertopeng untuk ditampilkan (mis. 1371********0001). */
    public function maskedNik(): ?string
    {
        $nik = preg_replace('/\D/', '', (string) $this->nik);

        if (strlen($nik) < 8) {
            return null;
        }

        return substr($nik, 0, 4) . str_repeat('*', strlen($nik) - 8) . substr($nik, -4);
    }
}
