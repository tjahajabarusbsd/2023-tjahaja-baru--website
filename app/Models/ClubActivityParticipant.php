<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Peserta acara klub.
 *
 * `status = active` berarti terdaftar sebagai peserta (menghitung kuota).
 * Bukti transfer disimpan di disk privat dan hanya dibuka lewat signed route.
 */
class ClubActivityParticipant extends Model
{
    use CrudTrait;

    public const STATUS_ACTIVE = 'active';

    public const STATUS = [
        'pending' => 'Menunggu persetujuan',
        'active' => 'Terdaftar',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ];

    protected $fillable = [
        'club_activity_id',
        'user_public_id',
        'status',
        'proof_path',
        'proof_uploaded_at',
        'reviewed_by',
        'reviewed_by_admin',
        'reviewed_at',
        'checked_in_at',
        'reject_reason',
        'terms_version',
    ];

    protected $casts = [
        'proof_uploaded_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'checked_in_at' => 'datetime',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ClubActivity::class, 'club_activity_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'reviewed_by');
    }

    public function reviewerAdmin(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'reviewed_by_admin');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function hasProof(): bool
    {
        return (bool) $this->proof_path;
    }
}
