<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubActivityParticipant;
use App\Models\ClubMember;
use App\Models\Notification;
use App\Models\UserPublic;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keanggotaan klub: gabung, setujui, tolak, dan penunjukan pengurus.
 *
 * Aturan (lihat docs/PERENCANAAN-KOMUNITAS.md §5.2):
 * - Klub `open` tanpa iuran -> langsung `active`.
 * - Klub `approval` atau beriuran -> `pending`, menunggu admin klub.
 * - `members_count` dihitung ulang dari baris `active`.
 */
class ClubMembershipService
{
    public function __construct(
        private CommunityService $community,
        private MotorFocusGate $focusGate,
    ) {
    }

    public function join(UserPublic $user, Club $club): ClubMember
    {
        // Gate fokus motor: klub dengan fokus tertentu hanya untuk pengguna
        // yang sudah punya motor terverifikasi sekategori (lihat MotorFocusGate).
        $eligibility = $this->focusGate->eligibility($club, $user);

        if ($eligibility['ok'] === false) {
            throw ValidationException::withMessages([
                'focus' => $eligibility['message'],
            ]);
        }

        $needsApproval = $club->membership_mode === 'approval' || (int) $club->fee_monthly > 0;
        $status = $needsApproval ? 'pending' : ClubMember::STATUS_ACTIVE;

        $member = DB::transaction(function () use ($user, $club, $status) {
            $member = $club->members()->firstOrNew(['user_public_id' => $user->id]);

            $member->fill([
                'role' => $member->role ?: 'anggota',
                'status' => $status,
                'terms_version' => (string) config('community.terms_version', 'v1'),
                'reject_reason' => null,
                'approved_by' => $status === ClubMember::STATUS_ACTIVE ? $user->id : null,
                'approved_at' => $status === ClubMember::STATUS_ACTIVE ? now() : null,
                'joined_at' => $status === ClubMember::STATUS_ACTIVE ? ($member->joined_at ?: now()) : null,
            ]);

            $member->save();

            return $member;
        });

        if ($status === ClubMember::STATUS_ACTIVE) {
            $club->refreshMembersCount();
        } else {
            $this->notifyAdmins($club, $user);
        }

        return $member->refresh();
    }

    public function approve(ClubMember $member, UserPublic $actor): ClubMember
    {
        $member->fill([
            'status' => ClubMember::STATUS_ACTIVE,
            'joined_at' => $member->joined_at ?: now(),
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'reject_reason' => null,
        ])->save();

        $member->club?->refreshMembersCount();

        $this->notify($member->user_public_id, $member->club, 'Permintaan bergabung disetujui', sprintf(
            'Kamu sekarang anggota %s.',
            $member->club?->name ?? 'klub'
        ));

        return $member->refresh();
    }

    public function reject(ClubMember $member, UserPublic $actor, ?string $reason = null): ClubMember
    {
        $member->fill([
            'status' => 'rejected',
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'reject_reason' => $reason,
        ])->save();

        $member->club?->refreshMembersCount();

        $this->notify($member->user_public_id, $member->club, 'Permintaan bergabung ditolak', sprintf(
            'Permintaan bergabungmu ke %s ditolak.%s',
            $member->club?->name ?? 'klub',
            $reason ? ' Alasan: ' . $reason : ''
        ));

        return $member->refresh();
    }

    /** Pengurus aktif klub (id pengguna). */
    public function adminIds(Club $club): array
    {
        return $club->adminMembers()->pluck('user_public_id')->all();
    }

    /**
     * Tautkan pengurus dari `proposed_officers` yang akunnya sudah ada
     * (dipakai saat verifikasi klub di T6).
     */
    public function syncProposedOfficers(Club $club): void
    {
        foreach ((array) ($club->proposed_officers ?? []) as $officer) {
            $userId = $officer['user_public_id'] ?? null;

            if (! $userId || ! in_array($officer['role'] ?? '', Club::ADMIN_ROLES, true)) {
                continue;
            }

            // Gerbang verifikasi identitas: pengurus hanya ditunjuk bila
            // akunnya sudah terverifikasi (KTP + swafoto).
            $officerUser = UserPublic::find($userId);

            if (! $officerUser || ! app(\App\Services\Identity\IdentityVerificationService::class)->isVerified($officerUser)) {
                continue;
            }

            $member = $club->members()->firstOrNew(['user_public_id' => $userId]);
            $member->fill([
                'role' => $officer['role'],
                'status' => ClubMember::STATUS_ACTIVE,
                'joined_at' => $member->joined_at ?: now(),
                'approved_at' => $member->approved_at ?: now(),
                'terms_version' => (string) config('community.terms_version', 'v1'),
            ])->save();
        }

        $club->refreshMembersCount();
    }

    /** Peserta aktif acara klub (untuk gate ulasan di T9). */
    public function attendedActivity(UserPublic $user, Club $club, ?int $activityId = null): ?ClubActivityParticipant
    {
        $query = ClubActivityParticipant::query()
            ->where('user_public_id', $user->id)
            ->where('status', ClubActivityParticipant::STATUS_ACTIVE)
            ->whereHas('activity', function ($q) use ($club, $activityId) {
                $q->where('club_id', $club->id)
                    ->whereDate('end_date', '<', now()->toDateString());

                if ($activityId) {
                    $q->where('id', $activityId);
                }
            });

        return $query->first();
    }

    private function notifyAdmins(Club $club, UserPublic $requester): void
    {
        $recipients = $this->adminIds($club);

        if (! in_array((int) $club->created_by, array_map('intval', $recipients), true)) {
            $recipients[] = (int) $club->created_by;
        }

        foreach (array_unique($recipients) as $id) {
            if ((int) $id === (int) $requester->id) {
                continue;
            }

            $this->notify($id, $club, 'Permintaan bergabung klub', sprintf(
                '%s ingin bergabung dengan %s. Tinjau di Kelola klub.',
                $requester->name,
                $club->name
            ));
        }
    }

    private function notify(int $userId, ?Club $club, string $title, string $description): void
    {
        if (! $club) {
            return;
        }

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
