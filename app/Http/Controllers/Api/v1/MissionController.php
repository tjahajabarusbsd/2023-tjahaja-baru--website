<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Account\ProfileCompletionPointService;
use App\Services\PointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class MissionController extends Controller
{
    public function __construct(
        private readonly ProfileCompletionPointService $profileCompletion,
        private readonly PointService $points,
    ) {
    }

    /**
     * GET /missions — daftar misi + progres untuk tab Misi.
     *
     * Misi sekali "Lengkapi profil + tambah motor" otomatis diberi Point
     * saat kedua langkah terpenuhi (idempoten di service).
     */
    public function index(): JsonResponse
    {
        $user = Auth::user();

        $award = $this->profileCompletion->awardIfEligible($user);
        $mission = $this->profileCompletion->mission($user);

        return ApiResponse::success('Misi berhasil diambil', [
            'missions' => [$mission],
            'points_awarded' => $award['awarded'],
            'points_balance' => $this->points->balance($user),
        ]);
    }
}
