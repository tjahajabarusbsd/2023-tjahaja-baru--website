<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Acara klub: touring (kind = tour) dan event (kind = event).
 *
 * Event resmi Tjahaja Baru tetap di tabel `events`; tabel ini hanya acara
 * yang dibuat admin klub terverifikasi.
 *
 * Biaya > 0 selalu butuh persetujuan peserta (`registration_mode` = approval)
 * dan wajib rekening, rincian penggunaan, serta kebijakan pengembalian dana.
 */
class ClubActivity extends Model
{
    use CrudTrait;

    public const KIND = [
        'tour' => 'Touring',
        'event' => 'Event',
    ];

    public const REGISTRATION_MODE = [
        'open' => 'Langsung gabung',
        'approval' => 'Persetujuan admin',
    ];

    public const STATUS = [
        'published' => 'Terbit',
        'cancelled' => 'Dibatalkan',
    ];

    public const CHECKIN_TOKEN_PREFIX = 'CLUB-';

    protected static function booted(): void
    {
        static::creating(function (ClubActivity $activity) {
            if (empty($activity->checkin_token)) {
                $activity->checkin_token = self::generateCheckinToken();
            }
        });
    }

    public static function generateCheckinToken(): string
    {
        return self::CHECKIN_TOKEN_PREFIX . Str::uuid()->toString();
    }

    public static function isClubCheckinCode(?string $code): bool
    {
        return str_starts_with(trim((string) $code), self::CHECKIN_TOKEN_PREFIX);
    }

    protected $fillable = [
        'club_id',
        'kind',
        'route_name',
        'route_distance_km',
        'route_stops',
        'custom_route',
        'title',
        'location',
        'start_date',
        'end_date',
        'meet_time',
        'quota',
        'fee',
        'registration_mode',
        'bank_account',
        'bank_holder',
        'fee_usage',
        'refund_policy',
        'status',
        'checkin_token',
        'cancel_reason',
        'cancelled_at',
        'cancelled_by',
        'cancelled_by_admin',
        'participants_count',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'route_stops' => 'array',
        'route_distance_km' => 'integer',
        'quota' => 'integer',
        'fee' => 'integer',
        'participants_count' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    /* ---------------------------------------------------------------------
     | Relasi
     | ------------------------------------------------------------------ */

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'created_by');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(UserPublic::class, 'cancelled_by');
    }

    public function cancelledByAdmin(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'cancelled_by_admin');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ClubActivityParticipant::class);
    }

    public function activeParticipants(): HasMany
    {
        return $this->participants()->where('status', ClubActivityParticipant::STATUS_ACTIVE);
    }

    /* ---------------------------------------------------------------------
     | Scope
     | ------------------------------------------------------------------ */

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereDate('start_date', '>=', now()->toDateString());
    }

    public function scopePast(Builder $query): Builder
    {
        return $query->whereDate('end_date', '<', now()->toDateString());
    }

    public function scopeOfKind(Builder $query, ?string $kind): Builder
    {
        return $kind ? $query->where('kind', $kind) : $query;
    }

    /* ---------------------------------------------------------------------
     | Status
     | ------------------------------------------------------------------ */

    public function isTour(): bool
    {
        return $this->kind === 'tour';
    }

    public function isFull(): bool
    {
        return (int) $this->participants_count >= (int) $this->quota;
    }

    public function isDone(): bool
    {
        return $this->end_date && $this->end_date->isPast();
    }

    /** Jendela check-in QR: tanggal mulai 00.00 s.d. tanggal selesai 23.59. */
    public function checkinWindow(): array
    {
        if (! $this->start_date || ! $this->end_date) {
            return [null, null];
        }

        return [
            $this->start_date->copy()->startOfDay(),
            $this->end_date->copy()->endOfDay(),
        ];
    }

    public function checkinOpen(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }

        [$from, $to] = $this->checkinWindow();

        if (! $from || ! $to) {
            return false;
        }

        return now()->between($from, $to);
    }

    public function needsPayment(): bool
    {
        return (int) $this->fee > 0;
    }

    /* ---------------------------------------------------------------------
     | Accessor tampilan (label mengikuti prototipe)
     | ------------------------------------------------------------------ */

    public function getRouteTitleAttribute(): string
    {
        return (string) ($this->route_name ?: $this->custom_route ?: $this->title ?: '');
    }

    /**
     * Label jarak di kartu touring: "± 97 km" bila terisi, atau
     * "Rute dari penyelenggara" (persis prototipe untuk rute bebas).
     */
    public function getRouteSubAttribute(): ?string
    {
        if (! $this->isTour()) {
            return null;
        }

        return $this->route_distance_km
            ? '± ' . (int) $this->route_distance_km . ' km'
            : 'Rute dari penyelenggara';
    }

    /** "SEN 22 DES 2026 · 07.00" */
    public function getDateLabelAttribute(): string
    {
        if (! $this->start_date) {
            return '';
        }

        return mb_strtoupper($this->start_date->copy()->locale('id')->isoFormat('ddd D MMM Y'))
            . ' · ' . $this->meet_time;
    }

    /** "Sen, 22 Des 2026" — tanggal mulai di detail acara. */
    public function getStartLabelAttribute(): string
    {
        return $this->start_date ? $this->fullDate($this->start_date) : '';
    }

    /** "Rab, 23 Des 2026" — tanggal selesai di detail acara. */
    public function getEndLabelAttribute(): string
    {
        return $this->end_date ? $this->fullDate($this->end_date) : '';
    }

    /** "Sen, 22 Des 2026" (kapital di awal, tanpa titik singkat). */
    private function fullDate($date): string
    {
        $text = $date->copy()->locale('id')->isoFormat('ddd, D MMM Y');

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /** "7 DES" — kartu event memakai blok tanggal. */
    public function getDayLabelAttribute(): string
    {
        return $this->start_date ? $this->start_date->format('j') : '';
    }

    public function getMonthLabelAttribute(): string
    {
        return $this->start_date
            ? mb_strtoupper($this->start_date->copy()->locale('id')->isoFormat('MMM'))
            : '';
    }

    /** Jumlah hari inklusif. */
    public function durationDays(): int
    {
        if (! $this->start_date || ! $this->end_date) {
            return 1;
        }

        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    /** "1 hari" / "2 hari" */
    public function getDurationTextAttribute(): string
    {
        return $this->durationDays() . ' hari';
    }

    public function getFeeTextAttribute(): string
    {
        return (int) $this->fee > 0
            ? 'Rp ' . number_format((int) $this->fee, 0, ',', '.')
            : 'Gratis';
    }

    /** "perlu persetujuan admin" / "langsung gabung" */
    public function getModeTextAttribute(): string
    {
        return ($this->needsPayment() || $this->registration_mode === 'approval')
            ? 'perlu persetujuan admin'
            : 'langsung gabung';
    }

    /** "18/30 peserta" */
    public function getParticipantsTextAttribute(): string
    {
        return sprintf('%d/%d peserta', (int) $this->participants_count, (int) $this->quota);
    }

    public function getSeatsLeftAttribute(): int
    {
        return max(0, (int) $this->quota - (int) $this->participants_count);
    }

    public function getRefundPolicyLabelAttribute(): ?string
    {
        if (! $this->refund_policy) {
            return null;
        }

        return config('community.refund_policies.' . $this->refund_policy);
    }

    /* ---------------------------------------------------------------------
     | Cache agregat
     | ------------------------------------------------------------------ */

    public function refreshParticipantsCount(): void
    {
        $this->forceFill([
            'participants_count' => $this->activeParticipants()->count(),
        ])->save();
    }
}
