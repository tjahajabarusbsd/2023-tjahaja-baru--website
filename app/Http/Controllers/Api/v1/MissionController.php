<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Account\ProfileCompletionPointService;
use App\Services\Mission\WeeklyMissionService;
use App\Services\PointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class MissionController extends Controller
{
    public function __construct(
        private readonly ProfileCompletionPointService $profileCompletion,
        private readonly WeeklyMissionService $weeklyMissions,
        private readonly PointService $points,
    ) {
    }

    /**
     * GET /missions — daftar misi + progres untuk tab Misi.
     *
     * - missions: misi sekali "Lengkapi profil + tambah motor".
     * - weekly: 3 misi ringan minggu berjalan (Senin-Minggu).
     *
     * Point kedua jenis misi diberikan otomatis dan idempoten di service.
     */
    public function index(): JsonResponse
    {
        $user = Auth::user();

        $profileAward = $this->profileCompletion->awardIfEligible($user);
        $weeklyAward = $this->weeklyMissions->awardIfEligible($user);
        $mission = $this->profileCompletion->mission($user);
        $weekly = $this->weeklyMissions->weeklyMissions($user);

        return ApiResponse::success('Misi berhasil diambil', [
            'missions' => [$mission],
            'weekly' => $weekly,
            'points_awarded' => (int) $profileAward['awarded'] + (int) $weeklyAward['awarded'],
            'points_balance' => $this->points->balance($user),
        ]);
    }
}
