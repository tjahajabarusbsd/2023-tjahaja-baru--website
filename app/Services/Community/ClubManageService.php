<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubActivityParticipant;
use App\Models\ClubMember;
use App\Models\NomorRangka;
use App\Models\UserPublic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Data halaman "Kelola klub saya" (pengurus klub).
 *
 * Hanya klub tempat pengguna menjadi pengurus aktif (ketua/sekretaris/
 * bendahara) yang muncul. Semua angka dihitung dari baris nyata, bukan
 * angka contoh.
 */
class ClubManageService
{
    /** Klub yang dikelola pengguna + ringkasan angka untuk tiga kartu tab. */
    public function clubs(UserPublic $user): Collection
    {
        return Club::query()
            ->whereHas('members', function ($query) use ($user) {
                $query->where('user_public_id', $user->id)
                    ->where('status', ClubMember::STATUS_ACTIVE)
                    ->whereIn('role', Club::ADMIN_ROLES);
            })
            ->withCount([
                'members as members_total' => fn ($q) => $q->where('status', ClubMember::STATUS_ACTIVE),
                'members as members_pending' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (Club $club) use ($user) {
                $myRole = $club->members()
                    ->where('user_public_id', $user->id)
                    ->value('role');

                return [
                    'id' => $club->id,
                    'name' => $club->name,
                    'initials' => $club->initials,
                    'avatar_color' => $club->avatar,
                    'status' => $club->status,
                    'status_label' => $club->status_label,
                    'members_count' => (int) $club->members_total,
                    'pending_count' => (int) $club->members_pending,
                    'rating' => $club->rating_text,
                    'reviews_count' => (int) $club->reviews_count,
                    'membership_mode' => $club->membership_mode,
                    'membership_mode_label' => $club->membership_mode_label,
                    'fee_text' => $club->fee_text,
                    'fee_monthly' => (int) $club->fee_monthly,
                    'bank_account' => $club->bank_account,
                    'my_role' => $myRole,
                    'my_role_label' => ClubMember::ROLE[$myRole] ?? null,
                    'aspects' => $this->aspects($club),
                    'admins' => $this->admins($club),
                    'activities' => $this->activities($club),
                ];
            });
    }

    /**
     * Anggota aktif klub (+ nama motor terverifikasi & jumlah acara diikuti).
     *
     * @return array{rows: Collection, total: int}
     */
    public function members(Club $club, ?string $search = null): array
    {
        $query = $club->members()
            ->where('status', ClubMember::STATUS_ACTIVE)
            ->with('user')
            ->orderByRaw("FIELD(role, 'ketua', 'sekretaris', 'bendahara', 'anggota')")
            ->orderBy('joined_at');

        $term = trim((string) $search);

        if ($term !== '') {
            $query->whereHas('user', fn ($q) => $q->where('name', 'like', '%' . $term . '%'));
        }

        $rows = $query->get();
        $total = $query->count();
        $motors = $this->motorsFor($rows->pluck('user_public_id')->all());
        $attended = $this->attendedCounts($club, $rows->pluck('user_public_id')->all());

        return [
            'rows' => $rows->map(fn (ClubMember $member) => [
                'member_id' => $member->id,
                'user_public_id' => $member->user_public_id,
                'name' => $member->user?->name ?? 'Anggota',
                'role' => $member->role,
                'role_label' => $member->role_label,
                'joined_label' => $member->joined_label,
                'motor' => $motors[$member->user_public_id] ?? null,
                'attended_count' => $attended[$member->user_public_id] ?? 0,
            ]),
            'total' => $total,
        ];
    }

    /** Permintaan bergabung yang menunggu keputusan pengurus (klub + acara). */
    public function requests(Club $club): Collection
    {
        $memberRows = $club->members()
            ->where('status', 'pending')
            ->with('user')
            ->orderBy('created_at')
            ->get()
            ->map(fn (ClubMember $member) => [
                'type' => 'member',
                'member_id' => $member->id,
                'user_public_id' => $member->user_public_id,
                'name' => $member->user?->name ?? 'Anggota',
                'what' => 'Gabung klub',
                'meta' => null,
                'has_proof' => false,
                'proof_url' => null,
                'created_label' => $member->created_at
                    ? $member->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                    : null,
            ]);

        $activityRows = ClubActivityParticipant::query()
            ->where('status', 'pending')
            ->whereHas('activity', fn ($query) => $query
                ->where('club_id', $club->id)
                ->where('status', 'published'))
            ->with(['activity', 'user'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (ClubActivityParticipant $participant) => [
                'type' => 'activity',
                'participant_id' => $participant->id,
                'activity_id' => $participant->club_activity_id,
                'user_public_id' => $participant->user_public_id,
                'name' => $participant->user?->name ?? 'Peserta',
                'what' => $participant->activity?->route_title ?: 'Daftar acara',
                'meta' => $participant->activity?->needsPayment()
                    ? $participant->activity->fee_text
                    : 'Gratis',
                'has_proof' => (bool) $participant->proof_path,
                'proof_url' => $participant->proof_path
                    ? URL::temporarySignedRoute('community.proof', now()->addMinutes(30), [
                        'participant' => $participant->id,
                    ])
                    : null,
                'created_label' => $participant->created_at
                    ? $participant->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                    : null,
            ]);

        return $memberRows->concat($activityRows)->values();
    }

    /** Acara klub untuk panel "Acara klub" di halaman Kelola. */
    private function activities(Club $club): Collection
    {
        return $club->activities()
            ->where('status', 'published')
            ->whereDate('end_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->orderBy('meet_time')
            ->get()
            ->map(fn ($activity) => [
                'id' => $activity->id,
                'kind' => $activity->kind,
                'title' => $activity->route_title ?: 'Acara',
                'date_label' => $activity->date_label,
                'participants_text' => $activity->participants_text,
                'fee_text' => $activity->fee_text,
                'fund_text' => $activity->needsPayment()
                    ? 'Dana masuk ke rekening klub · laporkan penggunaan setelah acara'
                    : 'Gratis',
            ])
            ->values();
    }

    private function aspects(Club $club): array
    {
        $aspects = [];

        foreach ((array) config('community.aspects', []) as $key => $label) {
            $column = Club::ASPECT_COLUMNS[$key] ?? null;
            $value = $column ? $club->{$column} : null;

            $aspects[] = [
                'key' => $key,
                'label' => $label,
                'value' => $value === null ? '-' : number_format((float) $value, 1, ',', '.'),
                'width' => (int) round((($value ?? 0) / 5) * 100),
            ];
        }

        return $aspects;
    }

    /** Pengurus aktif (ketua/sekretaris/bendahara) untuk panel admin klub. */
    private function admins(Club $club): Collection
    {
        return $club->members()
            ->where('status', ClubMember::STATUS_ACTIVE)
            ->whereIn('role', Club::ADMIN_ROLES)
            ->with('user')
            ->get()
            ->map(fn (ClubMember $member) => [
                'role' => $member->role,
                'role_label' => $member->role_label,
                'name' => $member->user?->name ?? 'Pengurus',
            ]);
    }

    /**
     * Motor terverifikasi terbaru per pengguna (satu query untuk semua baris).
     *
     * @param  array<int, int>  $userIds
     * @return array<int, string>
     */
    private function motorsFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return NomorRangka::query()
            ->whereIn('user_public_id', $userIds)
            ->whereIn('status_verifikasi', ['approved', 'verified'])
            ->orderByDesc('id')
            ->get(['user_public_id', 'nama_model'])
            ->unique('user_public_id')
            ->pluck('nama_model', 'user_public_id')
            ->filter()
            ->all();
    }

    /**
     * Jumlah acara klub yang sudah diikuti tiap anggota (Fase B mengisinya).
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    private function attendedCounts(Club $club, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return ClubActivityParticipant::query()
            ->whereIn('user_public_id', $userIds)
            ->where('status', ClubActivityParticipant::STATUS_ACTIVE)
            ->whereNotNull('checked_in_at')
            ->whereHas('activity', fn ($q) => $q->where('club_id', $club->id) && $q->where('status', 'published'))
            ->selectRaw('user_public_id, COUNT(*) as total')
            ->groupBy('user_public_id')
            ->pluck('total', 'user_public_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
