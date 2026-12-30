<?php

namespace App\Services\Bpr;

use App\Models\BprCreditApplication;
use App\Models\Notification;
use App\Services\Notification\FcmService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Aturan perubahan status pengajuan Dana Tunai (BPR) yang dijalankan dari
 * panel admin: transisi sah, progres langkah PWA, catatan petugas, dan
 * notifikasi ke pengguna. Satu sumber — jangan ubah status langsung dari
 * controller/Backpack.
 */
class BprApplicationService
{
    /** Status tujuan yang sah dari tiap status saat ini. */
    public const TRANSITIONS = [
        'submitted' => ['contacted', 'rejected', 'cancelled'],
        'contacted' => ['surveyed', 'rejected', 'cancelled'],
        'surveyed' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['disbursed', 'cancelled'],
        'disbursed' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    /**
     * Pilihan status untuk form admin: status sekarang + tujuan yang sah.
     *
     * @return array<string, string>
     */
    public function allowedOptions(BprCreditApplication $application): array
    {
        $current = (string) $application->status;
        $keys = array_merge([$current], self::TRANSITIONS[$current] ?? []);

        return collect($keys)
            ->unique()
            ->mapWithKeys(fn ($key) => [$key => BprCreditApplication::STATUS[$key] ?? $key])
            ->all();
    }

    public function updateStatus(
        BprCreditApplication $application,
        string $status,
        ?string $notes = null,
        ?int $adminId = null
    ): BprCreditApplication {
        if (! array_key_exists($status, BprCreditApplication::STATUS)) {
            throw ValidationException::withMessages([
                'status' => 'Status pengajuan tidak dikenal.',
            ]);
        }

        $old = (string) $application->status;

        if ($status === $old) {
            if ($notes !== null) {
                $application->forceFill(['notes' => $notes])->save();
            }

            return $application->refresh();
        }

        $allowed = self::TRANSITIONS[$old] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => 'Status tidak bisa diubah dari '
                    . BprCreditApplication::STATUS[$old] . ' ke '
                    . BprCreditApplication::STATUS[$status] . '.',
            ]);
        }

        $application = DB::transaction(function () use ($application, $status, $notes, $adminId) {
            $payload = [
                'status' => $status,
                'status_updated_at' => now(),
            ];

            if (in_array($status, ['rejected', 'cancelled'], true)) {
                // Pertahankan langkah terakhir yang sudah dilalui.
                $payload['progress_step'] = max(1, (int) $application->progress_step);
            } else {
                $stepKeys = array_keys(BprCreditApplication::STEPS);
                $position = array_search($status, $stepKeys, true);
                $payload['progress_step'] = $position === false ? 1 : $position + 1;
            }

            if ($notes !== null) {
                $payload['notes'] = $notes;
            }

            if ($adminId) {
                $payload['handled_by'] = $adminId;
            }

            $application->forceFill($payload)->save();

            return $application->refresh();
        });

        $this->notify($application);

        return $application;
    }

    /** Pembatalan pengajuan oleh pengguna; hanya boleh saat masih aktif. */
    public function cancelByUser(BprCreditApplication $application, ?string $reason = null): BprCreditApplication
    {
        $application = DB::transaction(function () use ($application, $reason) {
            $locked = BprCreditApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, BprCreditApplication::CANCELLABLE_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan ini tidak dapat dibatalkan.',
                ]);
            }

            $locked->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'status_updated_at' => now(),
                'progress_step' => max(1, (int) $locked->progress_step),
            ])->save();

            return $locked->refresh();
        });

        $this->notify($application);

        return $application;
    }

    private function notify(BprCreditApplication $application): void
    {
        $user = $application->user;

        if (! $user) {
            return;
        }

        [$title, $description] = $this->notificationCopy($application);
        $notes = $application->notes ? ' Catatan petugas: ' . $application->notes : '';

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => BprCreditApplication::class,
            'source_id' => $application->id,
            'category' => 'Dana Tunai',
            'title' => $title,
            'description' => $description . $notes,
            'is_read' => false,
        ]);

        DB::afterCommit(function () use ($user, $title, $description) {
            try {
                app(FcmService::class)->sendToUser($user, $title, $description);
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim FCM status pengajuan Dana Tunai', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        });
    }

    /** @return array{0:string, 1:string} */
    private function notificationCopy(BprCreditApplication $application): array
    {
        $no = $application->application_no;

        return match ($application->status) {
            'contacted' => [
                'Pengajuan Dana Tunai Dihubungi Petugas',
                "Petugas PT BPR Tjahaja Baru sudah menghubungi Anda terkait pengajuan {$no}.",
            ],
            'surveyed' => [
                'Survei Jaminan Pengajuan Dana Tunai',
                "Survei jaminan untuk pengajuan {$no} telah dilakukan.",
            ],
            'approved' => [
                'Pengajuan Dana Tunai Disetujui',
                "Pengajuan {$no} disetujui. Petugas BPR akan mengatur pencairan dana.",
            ],
            'disbursed' => [
                'Dana Tunai Dicairkan',
                "Dana pengajuan {$no} sudah dicairkan.",
            ],
            'rejected' => [
                'Pengajuan Dana Tunai Ditolak',
                "Pengajuan {$no} tidak dapat disetujui.",
            ],
            'cancelled' => [
                'Pengajuan Dana Tunai Dibatalkan',
                "Pengajuan {$no} telah dibatalkan.",
            ],
            default => [
                'Status Pengajuan Dana Tunai',
                "Status pengajuan {$no} diperbarui menjadi " . $application->statusLabel() . '.',
            ],
        };
    }
}
