<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keanggotaan klub.
 *
 * `status = active` berarti anggota sah (tombol "Anggota ✓").
 * Peran ketua/sekretaris/bendahara adalah pengurus; maksimal 3 baris
 * pengurus per klub (divalidasi di ClubMembershipService).
 */
class ClubMember extends Model
{
    use CrudTrait;

    public const STATUS_ACTIVE = 'active';

    public const ROLE = [
        'ketua' => 'Ketua',
        'sekretaris' => 'Sekretaris',
        'bendahara' => 'Bendahara',
        'anggota' => 'Anggota',
    ];

    public const STATUS = [
        'pending' => 'Menunggu persetujuan',
        'active' => 'Anggota aktif',
        'rejected' => 'Ditolak',
        'left' => 'Keluar',
    ];

    protected $fillable = [
        'club_id',
        'user_public_id',
        'role',
        'status',
        'joined_at',
        'approved_by',
        'approved_at',
        'reject_reason',
        'terms_version',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'approved_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeAdmins(Builder $query): Builder
    {
        return $query->whereIn('role', Club::ADMIN_ROLES);
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, Club::ADMIN_ROLES, true) && $this->status === self::STATUS_ACTIVE;
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLE[$this->role] ?? (string) $this->role;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    /** Label tombol di kartu/detail klub (mengikuti prototipe). */
    public function buttonLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Anggota ✓',
            'pending' => 'Menunggu admin',
            'rejected' => 'Ajukan ulang',
            default => 'Gabung',
        };
    }

    /** member | pending | join — dipakai PWA untuk warna chip. */
    public function buttonState(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'member',
            'pending' => 'pending',
            default => 'join',
        };
    }

    /** "Bergabung 3 Mar 2026" — kosong bila belum bergabung. */
    public function getJoinedLabelAttribute(): string
    {
        return $this->joined_at
            ? 'Bergabung ' . $this->joined_at->copy()->locale('id')->isoFormat('D MMM YYYY')
            : '';
    }
}
