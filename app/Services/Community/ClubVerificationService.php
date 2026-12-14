<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\Notification;
use App\Models\UserPublic;

/**
 * Verifikasi klub oleh super admin (Backpack).
 *
 * Dipanggil setelah Backpack menyimpan perubahan `status` pada sebuah klub:
 * - `verified`: catat verifikator & waktu, tunjuk pengurus dari
 *   `proposed_officers` yang akunnya sudah ada, beri tahu pembuat & pengurus.
 * - `rejected`: simpan alasan, beri tahu pembuat.
 *
 * Tidak ada perubahan status lain yang diproses di sini.
 */
class ClubVerificationService
{
    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    public function __construct(private ClubMembershipService $membership)
    {
    }

    /** Panggil setelah entry disimpan; aman bila status tidak berubah. */
    public function handle(Club $club, ?string $previousStatus = null): void
    {
        // `save()` menyinkronkan original attributes, jadi status lama harus
        // dikirim dari pemanggil (controller membacanya sebelum simpan).
        $previous = $previousStatus ?? $club->getOriginal('status');

        if ($previous === $club->status) {
            return;
        }

        if ($club->status === self::STATUS_VERIFIED) {
            $this->verify($club);
        }

        if ($club->status === self::STATUS_REJECTED) {
            $this->reject($club);
        }
    }

    public function verify(Club $club): void
    {
        $club->forceFill([
            'verified_by' => auth()->guard('web')->id(),
            'verified_at' => now(),
            'reject_reason' => null,
        ])->saveQuietly();

        // Tunjuk ketua/sekretaris/bendahara yang akunnya sudah terdaftar.
        $this->membership->syncProposedOfficers($club);

        $this->notify($club->created_by, $club, 'Klub diverifikasi', sprintf(
            '%s sudah terverifikasi Tjahaja Baru dan sekarang tampil untuk publik.',
            $club->name
        ));

        foreach ($this->membership->adminIds($club) as $userId) {
            if ((int) $userId === (int) $club->created_by) {
                continue;
            }

            $this->notify($userId, $club, 'Kamu ditunjuk sebagai pengurus', sprintf(
                'Kamu ditunjuk sebagai pengurus %s. Buka Kelola klub untuk melihat anggota.',
                $club->name
            ));
        }
    }

    public function reject(Club $club): void
    {
        $club->forceFill([
            'verified_by' => auth()->guard('web')->id(),
            'verified_at' => $club->verified_at,
        ])->saveQuietly();

        $this->notify($club->created_by, $club, 'Pendaftaran klub ditolak', sprintf(
            'Pendaftaran %s ditolak.%s',
            $club->name,
            $club->reject_reason ? ' Alasan: ' . $club->reject_reason : ''
        ));
    }

    private function notify(int $userId, Club $club, string $title, string $description): void
    {
        Notification::create([
            'user_public_id' => $userId,
            'source_type' => Club::class,
            'source_id' => $club->id,
            'category' => 'Komunitas',
            'title' => $title,
            'description' => $description,
            'is_read' => false,
        ]);
    }
}
