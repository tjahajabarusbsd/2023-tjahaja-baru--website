<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Jejak siapa membuka dokumen identitas (KTP/KK/swafoto). Wajib ditulis
 * setiap kali admin melihat berkas lewat rute terlindungi.
 */
class IdentityDocumentAccessLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'admin_user_id',
        'subject_type',
        'subject_id',
        'jenis',
        'ip',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }
}
