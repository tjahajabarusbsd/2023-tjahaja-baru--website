<?php

namespace App\Http\Controllers\Api\v1\Community;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubActivityParticipant;
use App\Models\ClubMember;
use App\Models\UserPublic;
use App\Services\Community\ClubActivityService;
use App\Services\Community\ClubManageService;
use App\Services\Community\ClubMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Halaman "Kelola klub saya" untuk pengurus klub (T7).
 *
 * Semua endpoint butuh Bearer token konsumen dan hanya boleh diakses
 * pengurus aktif klub tersebut (ketua/sekretaris/bendahara). Klub lain
 * menghasilkan 403.
 */
class ClubManageController extends Controller
{
    public function __construct(
        private ClubManageService $manage,
        private ClubMembershipService $membership,
        private ClubActivityService $activities,
    ) {
    }

    /** GET /api/v1/community/manage/clubs */
    public function clubs(): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();

        $items = $this->manage->clubs($user);

        return ApiResponse::success(
            $items->isNotEmpty() ? 'Daftar klub yang kamu kelola' : 'Kamu belum mengelola klub',
            ['items' => $items->values()]
        );
    }

    /** GET /api/v1/community/manage/clubs/{id}/members?q=&per_page= */
    public function members(Request $request, int $id): JsonResponse
    {
        $club = $this->guardClub($id);

        if ($club instanceof JsonResponse) {
            return $club;
        }

        $result = $this->manage->members($club, (string) $request->query('q', ''));

        return ApiResponse::success('Daftar anggota klub berhasil diambil', [
            'club_id' => $club->id,
            'items' => $result['rows']->values(),
            'total' => $result['total'],
            'note' => 'Data anggota hanya terlihat oleh admin klub.',
        ]);
    }

    /** GET /api/v1/community/manage/clubs/{id}/requests */
    public function requests(int $id): JsonResponse
    {
        $club = $this->guardClub($id);

        if ($club instanceof JsonResponse) {
            return $club;
        }

        return ApiResponse::success('Permintaan bergabung berhasil diambil', [
            'club_id' => $club->id,
            'items' => $this->manage->requests($club)->values(),
        ]);
    }

    /** POST /api/v1/community/manage/clubs/{id}/requests/{member}/approve */
    public function approve(int $id, int $memberId): JsonResponse
    {
        $club = $this->guardClub($id);

        if ($club instanceof JsonResponse) {
            return $club;
        }

        $member = $this->guardRequest($club, $memberId);

        if ($member instanceof JsonResponse) {
            return $member;
        }

        $member = $this->membership->approve($member, auth()->user());
        $club->refresh();

        return ApiResponse::success('Permintaan bergabung disetujui', [
            'member_id' => $member->id,
            'status' => $member->status,
            'status_label' => $member->status_label,
            'members_count' => (int) $club->members_count,
        ]);
    }

    /** POST /api/v1/community/manage/clubs/{id}/requests/{member}/reject */
    public function reject(Request $request, int $id, int $memberId): JsonResponse
    {
        $club = $this->guardClub($id);

        if ($club instanceof JsonResponse) {
            return $club;
        }

        $member = $this->guardRequest($club, $memberId);

        if ($member instanceof JsonResponse) {
            return $member;
        }

        $reason = trim((string) $request->input('reason', ''));

        $member = $this->membership->reject($member, auth()->user(), $reason !== '' ? $reason : null);
        $club->refresh();

        return ApiResponse::success('Permintaan bergabung ditolak', [
            'member_id' => $member->id,
            'status' => $member->status,
            'status_label' => $member->status_label,
            'members_count' => (int) $club->members_count,
        ]);
    }

    /** Klub harus ada dan pengguna harus pengurus aktifnya. */
    private function guardClub(int $id): Club|JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $club->isManagedBy(auth()->user())) {
            return ApiResponse::error('Hanya pengurus klub ini yang boleh mengakses.', 403);
        }

        return $club;
    }

    /** POST /api/v1/community/manage/clubs/{id}/participants/{participant}/approve */
    public function approveParticipant(int $id, int $participantId): JsonResponse
    {
        $club = $this->guardClub($id);

        if ($club instanceof JsonResponse) {
            return $club;
        }

        $participant = $this->guardParticipant($club, $participantId);

        if ($participant instanceof JsonResponse) {
            return $participant;
        }

        $participant = $this->activities->approveParticipant($participant, auth()->user());

        return ApiResponse::success('Pendaftaran acara disetujui', [
            'participant_id' => $participant->id,
            'status' => $participant->status,
            'participants_count' => (int) $participant->activity?->participants_count,
            'participants_text' => $participant->activity?->participants_text,
        ]);
    }

    /** POST /api/v1/community/manage/clubs/{id}/participants/{participant}/reject */
    public function rejectParticipant(Request $request, int $id, int $participantId): JsonResponse
    {
        $club = $this->guardClub($id);

        if ($club instanceof JsonResponse) {
            return $club;
        }

        $participant = $this->guardParticipant($club, $participantId);

        if ($participant instanceof JsonResponse) {
            return $participant;
        }

        $reason = trim((string) $request->input('reason', ''));

        $participant = $this->activities->rejectParticipant(
            $participant,
            auth()->user(),
            $reason !== '' ? $reason : null
        );

        return ApiResponse::success('Pendaftaran acara ditolak', [
            'participant_id' => $participant->id,
            'status' => $participant->status,
            'participants_count' => (int) $participant->activity?->participants_count,
            'participants_text' => $participant->activity?->participants_text,
        ]);
    }

    /** Peserta acara harus milik acara klub ini dan masih menunggu. */
    private function guardParticipant(Club $club, int $participantId): ClubActivityParticipant|JsonResponse
    {
        $participant = ClubActivityParticipant::query()
            ->whereKey($participantId)
            ->whereHas('activity', fn ($query) => $query->where('club_id', $club->id))
            ->first();

        if (! $participant) {
            return ApiResponse::error('Pendaftaran tidak ditemukan', 404);
        }

        if ($participant->status !== 'pending') {
            return ApiResponse::error('Pendaftaran ini sudah diproses.', 409);
        }

        return $participant;
    }

    /** Baris anggota harus milik klub ini dan masih menunggu. */
    private function guardRequest(Club $club, int $memberId): ClubMember|JsonResponse
    {
        $member = $club->members()->whereKey($memberId)->first();

        if (! $member) {
            return ApiResponse::error('Permintaan tidak ditemukan', 404);
        }

        if ($member->status !== 'pending') {
            return ApiResponse::error('Permintaan ini sudah diproses.', 409);
        }

        return $member;
    }
}
