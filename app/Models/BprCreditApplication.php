<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BprCreditApplication extends Model
{
    use CrudTrait;
    use HasFactory;

    protected $fillable = [
        'application_no',
        'user_public_id',
        'amount',
        'tenor',
        'monthly_installment',
        'admin_fee',
        'collateral_type',
        'documents',
        'status',
        'progress_step',
        'status_updated_at',
        'cancelled_at',
        'cancel_reason',
        'submitted_at',
        'handled_by',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'monthly_installment' => 'decimal:2',
        'admin_fee' => 'decimal:2',
        'documents' => 'array',
        'progress_step' => 'integer',
        'submitted_at' => 'datetime',
        'status_updated_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** Semua status yang dikenal beserta label Indonesianya. */
    public const STATUS = [
        'submitted' => 'Diajukan',
        'contacted' => 'Dihubungi',
        'surveyed' => 'Survei Jaminan',
        'approved' => 'Disetujui',
        'disbursed' => 'Dicairkan',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ];

    /** Status yang masih berjalan (mengunci pengajuan baru). */
    public const ACTIVE_STATUSES = ['submitted', 'contacted', 'surveyed', 'approved'];

    /** Status yang boleh dibatalkan oleh pengguna. */
    public const CANCELLABLE_STATUSES = ['submitted', 'contacted', 'surveyed', 'approved'];

    /** Urutan langkah pada bar step di PWA (tanpa status terminal ditolak). */
    public const STEPS = [
        'submitted' => 'Diajukan',
        'contacted' => 'Dihubungi',
        'surveyed' => 'Survei Jaminan',
        'approved' => 'Disetujui',
        'disbursed' => 'Dicairkan',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function handler()
    {
        return $this->belongsTo(\App\User::class, 'handled_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    /**
     * Langkah bar untuk PWA. `done` true untuk langkah yang sudah dilalui,
     * `active` untuk langkah yang sedang berjalan (tidak ada saat ditolak).
     *
     * @return array<int, array{key:string,label:string,done:bool,active:bool}>
     */
    public function stepsProgress(): array
    {
        $step = max(1, min(count(self::STEPS), (int) $this->progress_step));
        $isRejected = in_array($this->status, ['rejected', 'cancelled'], true);
        $index = 0;
        $steps = [];

        foreach (self::STEPS as $key => $label) {
            $index++;
            $steps[] = [
                'key' => $key,
                'label' => $label,
                'done' => $index <= $step,
                'active' => ! $isRejected && $index === $step,
            ];
        }

        return $steps;
    }
}
