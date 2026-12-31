<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ulasan klub.
 *
 * Hanya anggota aktif yang ikut acara klub yang sudah selesai boleh menulis
 * (gate di ClubReviewService). Status default `approved` (langsung tampil);
 * admin bisa menyembunyikan (`hidden`).
 */
class ClubReview extends Model
{
    use CrudTrait;

    public const STATUS_APPROVED = 'approved';

    public const STATUS = [
        'approved' => 'Tampil',
        'hidden' => 'Disembunyikan',
    ];

    protected $fillable = [
        'club_id',
        'club_activity_id',
        'user_public_id',
        'rating_overall',
        'rating_org',
        'rating_safety',
        'rating_cost',
        'rating_punctuality',
        'body',
        'status',
        'moderation_note',
        'moderated_by',
        'moderated_at',
        'terms_version',
    ];

    protected $casts = [
        'rating_overall' => 'integer',
        'rating_org' => 'integer',
        'rating_safety' => 'integer',
        'rating_cost' => 'integer',
        'rating_punctuality' => 'integer',
        'moderated_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ClubActivity::class, 'club_activity_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    /** FK ke tabel `users` (admin Backpack), bukan `staffs`. */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'moderated_by');
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    /** Nama depan saja — prototipe: "Ulasan tampil dengan nama depanmu." */
    public function getAuthorFirstNameAttribute(): string
    {
        $name = trim((string) optional($this->user)->name);

        return $name === '' ? 'Anggota' : explode(' ', $name)[0];
    }

    /** Konteks acara: "Touring Lembah Anai, Nov" — dipakai kartu ulasan. */
    public function getContextLabelAttribute(): string
    {
        $activity = $this->activity;

        if (! $activity) {
            return '';
        }

        $title = $activity->route_title ?: $activity->title ?: 'Acara klub';
        $month = $activity->start_date
            ? $activity->start_date->copy()->locale('id')->isoFormat('MMM')
            : '';

        return trim($title . ($month ? ', ' . $month : ''));
    }
}
