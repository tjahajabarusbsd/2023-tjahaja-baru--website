<?php

namespace App\Http\Controllers\Api\v1\Community;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Community\StoreClubReviewRequest;
use App\Http\Requests\Community\UpdateClubReviewRequest;
use App\Models\Club;
use App\Models\ClubReview;
use App\Services\Community\ClubReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * T9 — tulis/ubah ulasan klub oleh anggota yang sudah check-in QR.
 */
class ClubReviewController extends Controller
{
    public function __construct(private readonly ClubReviewService $reviews)
    {
    }

    /** GET /api/v1/community/clubs/{id}/review-options */
    public function options(Request $request, int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        try {
            $data = $this->reviews->options($club, $request->user());
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 422);
        }

        return ApiResponse::success('Opsi ulasan berhasil diambil', $data);
    }

    /** POST /api/v1/community/clubs/{id}/reviews */
    public function store(StoreClubReviewRequest $request, int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        try {
            $review = $this->reviews->create($request->user(), $club, $request->validated());
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 422);
        }

        return ApiResponse::success('Ulasan terkirim.', [
            'id' => $review->id,
            'status' => $review->status,
            'status_label' => $review->status_label,
            'message' => 'Ulasan terkirim.',
        ], 201);
    }

    /** PUT /api/v1/community/clubs/{id}/reviews/{review} */
    public function update(UpdateClubReviewRequest $request, int $id, int $reviewId): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        $review = ClubReview::query()->whereKey($reviewId)->where('club_id', $club->id)->first();

        if (! $review) {
            return ApiResponse::error('Ulasan tidak ditemukan', 404);
        }

        try {
            $review = $this->reviews->update($request->user(), $club, $review, $request->validated());
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 422);
        }

        return ApiResponse::success('Ulasan diperbarui.', [
            'id' => $review->id,
            'status' => $review->status,
            'status_label' => $review->status_label,
            'message' => 'Ulasan diperbarui.',
        ]);
    }

    /** GET /api/v1/community/manage/clubs/{id}/reviews */
    public function manageIndex(Request $request, int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $club->isManagedBy($request->user())) {
            return ApiResponse::error('Hanya pengurus klub ini yang boleh mengakses.', 403);
        }

        return ApiResponse::success('Ulasan klub berhasil diambil', [
            'club_id' => $club->id,
            'items' => $this->reviews->reviewsForManage($club)->values(),
            'reviews_count' => (int) $club->reviews_count,
            'rating_value' => $club->rating_overall,
        ]);
    }
}
