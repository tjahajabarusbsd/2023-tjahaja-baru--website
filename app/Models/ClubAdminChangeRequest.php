<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permintaan perubahan admin klub.
 *
 * Diajukan pengurus, diputuskan super admin di Backpack. Saat disetujui,
 * peran di `club_members` diubah dalam satu transaksi
 * (lihat ClubAdminChangeService).
 */
class ClubAdminChangeRequest extends Model
{
    use CrudTrait;

    public const ACTION = [
        'add' => 'Tambah',
        'replace' => 'Ganti',
        'remove' => 'Cabut',
    ];

    public const ROLE = [
        'ketua' => 'Ketua',
        'sekretaris' => 'Sekretaris',
        'bendahara' => 'Bendahara',
    ];

    public const STATUS = [
        'pending' => 'Menunggu persetujuan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
    ];

    protected $fillable = [
        'club_id',
        'requested_by',
        'action',
        'role',
        'current_user_id',
        'new_user_id',
        'new_name',
        'new_phone',
        'reason',
        'berita_acara_path',
        'status',
        'reviewed_by',
        'reviewed_at',
        'decision_note',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'requested_by');
    }

    public function currentUser(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'current_user_id');
    }

    public function newUser(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'new_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTION[$this->action] ?? (string) $this->action;
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLE[$this->role] ?? (string) $this->role;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }
}
