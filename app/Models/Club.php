<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Klub komunitas.
 *
 * Alur status: pending -> verified / rejected (oleh super admin di Backpack).
 * Hanya `verified` yang tampil untuk publik dan boleh menerbitkan acara.
 * Rating & jumlah anggota adalah cache agregat; jangan menulis nilainya
 * manual, panggil refreshRatings()/refreshMembersCount().
 */
class Club extends Model
{
    use CrudTrait;

    public const STATUS = [
        'pending' => 'Menunggu verifikasi',
        'verified' => 'Terverifikasi',
        'rejected' => 'Ditolak',
        'withdrawn' => 'Ditarik pendaftar',
        'suspended' => 'Ditangguhkan',
    ];

    /** Pemetaan aspek → kolom cache di tabel clubs. */
    public const ASPECT_COLUMNS = [
        'org' => 'rating_org',
        'safety' => 'rating_safety',
        'cost' => 'rating_cost',
        'punctuality' => 'rating_punctuality',
    ];

    /** Peran pengurus yang boleh mengelola klub (maks. 3 orang). */
    public const ADMIN_ROLES = ['ketua', 'sekretaris', 'bendahara'];

    protected $fillable = [
        'name',
        'city',
        'focus',
        'membership_mode',
        'fee_monthly',
        'bank_account',
        'avatar_color',
        'status',
        'verified_by',
        'verified_at',
        'reject_reason',
        'members_count',
        'reviews_count',
        'rating_overall',
        'rating_org',
        'rating_safety',
        'rating_cost',
        'rating_punctuality',
        'proposed_officers',
        'created_by',
    ];

    protected $casts = [
        'fee_monthly' => 'integer',
        'members_count' => 'integer',
        'reviews_count' => 'integer',
        'rating_overall' => 'float',
        'rating_org' => 'float',
        'rating_safety' => 'float',
        'rating_cost' => 'float',
        'rating_punctuality' => 'float',
        'proposed_officers' => 'array',
        'verified_at' => 'datetime',
    ];

    /* ---------------------------------------------------------------------
     | Relasi
     | ------------------------------------------------------------------ */

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'verified_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ClubMember::class);
    }

    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', ClubMember::STATUS_ACTIVE);
    }

    /** Anggota dengan peran pengurus (ketua/sekretaris/bendahara). */
    public function adminMembers(): HasMany
    {
        return $this->activeMembers()->whereIn('role', self::ADMIN_ROLES);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClubActivity::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ClubReview::class);
    }

    public function adminChangeRequests(): HasMany
    {
        return $this->hasMany(ClubAdminChangeRequest::class);
    }

    /* ---------------------------------------------------------------------
     | Scope
     | ------------------------------------------------------------------ */

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', 'verified');
    }

    public function scopeOfFocus(Builder $query, ?string $focus): Builder
    {
        return $focus ? $query->where('focus', $focus) : $query;
    }

    public function scopeInCity(Builder $query, ?string $city): Builder
    {
        return $city ? $query->where('city', $city) : $query;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', '%' . $term . '%')
                ->orWhere('city', 'like', '%' . $term . '%');
        });
    }

    /* ---------------------------------------------------------------------
     | Status
     | ------------------------------------------------------------------ */

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    /** True bila pengguna adalah pengurus aktif klub ini. */
    public function isManagedBy(?UserPublic $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->members()
            ->where('user_public_id', $user->id)
            ->where('status', ClubMember::STATUS_ACTIVE)
            ->whereIn('role', self::ADMIN_ROLES)
            ->exists();
    }

    /* ---------------------------------------------------------------------
     | Accessor tampilan (label mengikuti prototipe)
     | ------------------------------------------------------------------ */

    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $letters = array_map(fn ($word) => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters));
    }

    /** Warna blok inisial: kolom avatar_color, atau palet dari config. */
    public function getAvatarAttribute(): string
    {
        if ($this->avatar_color) {
            return $this->avatar_color;
        }

        $palette = (array) config('community.avatar_colors', ['#1442C8']);
        $index = crc32(mb_strtolower((string) $this->name)) % max(1, count($palette));

        return $palette[$index] ?? '#1442C8';
    }

    public function getFocusLabelAttribute(): string
    {
        return config('community.focus.' . $this->focus, ucfirst((string) $this->focus));
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    public function getMembershipModeLabelAttribute(): string
    {
        return config('community.membership_modes.' . $this->membership_mode, (string) $this->membership_mode);
    }

    /** "perlu persetujuan admin" / "langsung gabung" — sama dengan prototipe. */
    public function getModeTextAttribute(): string
    {
        return ($this->fee_monthly > 0 || $this->membership_mode === 'approval')
            ? 'perlu persetujuan admin'
            : 'langsung gabung';
    }

    public function getFeeTextAttribute(): string
    {
        return $this->fee_monthly > 0
            ? 'Rp ' . number_format((int) $this->fee_monthly, 0, ',', '.')
            : 'Gratis';
    }

    /** "4,6" atau "baru" (belum ada ulasan) — sama dengan prototipe. */
    public function getRatingTextAttribute(): string
    {
        return $this->rating_overall === null
            ? 'baru'
            : number_format((float) $this->rating_overall, 1, ',', '.');
    }

    /** "Maxi · Padang · 312 anggota" */
    public function getMetaTextAttribute(): string
    {
        return sprintf('%s · %s · %d anggota', $this->focus_label, $this->city, (int) $this->members_count);
    }

    /* ---------------------------------------------------------------------
     | Cache agregat
     | ------------------------------------------------------------------ */

    public function refreshMembersCount(): void
    {
        $this->forceFill([
            'members_count' => $this->members()->where('status', ClubMember::STATUS_ACTIVE)->count(),
        ])->save();
    }

    /**
     * Hitung ulang rata-rata aspek dari ulasan yang tampil.
     * Ulasan tanpa nilai aspek tidak ikut menurunkan rata-rata (avg
     * mengabaikan NULL).
     */
    public function refreshRatings(): void
    {
        $visible = fn () => $this->reviews()->where('status', ClubReview::STATUS_APPROVED);

        $count = $visible()->count();

        $payload = [
            'reviews_count' => $count,
            'rating_overall' => $count ? round((float) $visible()->avg('rating_overall'), 2) : null,
        ];

        foreach (self::ASPECT_COLUMNS as $column) {
            $payload[$column] = $count ? round((float) $visible()->avg($column), 2) : null;
        }

        $this->forceFill($payload)->save();
    }
}
