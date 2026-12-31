<?php

namespace App\Http\Controllers\Api\v1\Community;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Community\StoreAdminChangeRequest;
use App\Models\Club;
use App\Services\Community\ClubAdminChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * T10 — pengajuan perubahan pengurus klub oleh pengurus aktif.
 */
class ClubAdminChangeController extends Controller
{
    public function __construct(private readonly ClubAdminChangeService $service)
    {
    }

    /** GET /api/v1/community/manage/clubs/{id}/admin-requests */
    public function index(Request $request, int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $club->isManagedBy($request->user())) {
            return ApiResponse::error('Hanya pengurus klub ini yang boleh mengakses.', 403);
        }

        return ApiResponse::success('Pengajuan perubahan admin berhasil diambil', $this->service->history($club));
    }

    /** POST /api/v1/community/manage/clubs/{id}/admin-requests */
    public function store(StoreAdminChangeRequest $request, int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        try {
            $row = $this->service->submit(
                $request->user(),
                $club,
                $request->validated(),
                $request->file('berita_acara')
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 422);
        }

        $subject = $row->action === 'remove'
            ? ($row->currentUser?->name ?: $row->role_label)
            : ($row->newUser?->name ?: $row->new_name);

        return ApiResponse::success(
            'Diajukan: ' . $row->action_label . ' ' . $row->role_label . ' ' . $subject
                . ' · menunggu persetujuan Tjahaja Baru',
            [
                'id' => $row->id,
                'status' => $row->status,
                'status_label' => $row->status_label,
                'action_label' => $row->action_label,
                'role_label' => $row->role_label,
            ],
            201
        );
    }
}
