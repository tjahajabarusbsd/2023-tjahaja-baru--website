<?php

namespace App\Http\Controllers\Api\v1\Community;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Community\JoinClubRequest;
use App\Models\Club;
use App\Models\UserPublic;
use App\Services\Community\ClubMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Keanggotaan klub — endpoint tulis (T4).
 *
 * Gabung klub hanya butuh centang syarat & ketentuan. Klub `open` tanpa
 * iuran langsung menjadikan pengguna anggota; klub `approval`/beriuran
 * membuat baris `pending` yang menunggu admin klub (T7).
 */
class ClubMembershipController extends Controller
{
    public function __construct(private ClubMembershipService $membership)
    {
    }

    /** POST /api/v1/community/clubs/{id}/join */
    public function join(JoinClubRequest $request, int $id): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();

        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $club->isVerified()) {
            return ApiResponse::error('Klub belum diverifikasi Tjahaja Baru.', 403);
        }

        $existing = $club->members()->where('user_public_id', $user->id)->first();

        if ($existing && $existing->status === 'active') {
            return ApiResponse::error('Kamu sudah anggota klub ini.', 409);
        }

        if ($existing && $existing->status === 'pending') {
            return ApiResponse::error('Permintaanmu masih ditinjau admin.', 409);
        }

        try {
            $member = $this->membership->join($user, $club);
        } catch (ValidationException $exception) {
            return ApiResponse::error($exception->validator->errors()->first(), 422);
        }

        $club->refresh();

        $isActive = $member->status === 'active';

        return ApiResponse::success(
            $isActive
                ? 'Kamu sudah bergabung dengan ' . $club->name . '.'
                : 'Permintaan bergabung terkirim. Admin klub akan meninjau.',
            [
                'club_id' => $club->id,
                'club_name' => $club->name,
                'status' => $member->status,
                'status_label' => $member->status_label,
                'btn_label' => $member->buttonLabel(),
                'btn_state' => $member->buttonState(),
                'members_count' => (int) $club->members_count,
                'joined_label' => $member->joined_label,
            ],
            201
        );
    }
}
