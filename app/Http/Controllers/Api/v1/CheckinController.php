<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\DailyCheckin;
use App\Services\Mission\WeeklyMissionService;
use App\Services\PointService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CheckinController extends Controller
{
    public function __construct(
        private readonly PointService $points,
        private readonly WeeklyMissionService $weeklyMissions
    ) {
    }

    public function status(): JsonResponse
    {
        $user = Auth::user();
        $today = now()->toDateString();

        $checkin = DailyCheckin::where('user_public_id', $user->id)
            ->where('checkin_date', $today)
            ->first();

        return ApiResponse::success('Status check-in berhasil diambil', [
            'checked_in' => $checkin !== null,
            'today_points' => $checkin?->points ?? 0,
            'streak' => $this->streak($user->id),
            'daily_used' => $this->points->dailyUsed($user),
            'daily_cap' => $this->points->dailyCap(),
            'balance' => $this->points->balance($user),
        ]);
    }

    public function store(): JsonResponse
    {
        $user = Auth::user();
        $today = now()->toDateString();
        $reward = (int) config('points.checkin_points', 5);

        if (DailyCheckin::where('user_public_id', $user->id)->where('checkin_date', $today)->exists()) {
            return ApiResponse::error('Kamu sudah check-in hari ini', 409);
        }

        DB::beginTransaction();

        try {
            // Baris unik (user + tanggal) menjadi pengunci idempotensi:
            // dua request bersamaan hanya satu yang bisa membuat baris.
            $checkin = DailyCheckin::create([
                'user_public_id' => $user->id,
                'checkin_date' => $today,
                'points' => 0,
            ]);

            $result = $this->points->award($user, $reward, PointService::RULE_CHECKIN, [
                'source' => $checkin,
                'idempotency_key' => 'checkin:' . $user->id . ':' . $today,
                'activity_type' => 'Check-in',
                'title' => 'Check-in harian',
                'note' => 'Check-in harian ' . $today,
            ]);

            $checkin->update([
                'points' => $result['awarded'],
                'point_transaction_id' => $result['transaction_id'],
            ]);

            DB::commit();

            // Misi "Check-in 3 hari" dicek setelah check-in hari ini tersimpan.
            $this->weeklyMissions->awardIfEligible($user);

            $message = $result['awarded'] > 0
                ? 'Check-in berhasil. +' . $result['awarded'] . ' Point.'
                : 'Check-in tercatat, tetapi batas Point harian sudah tercapai.';

            return ApiResponse::success($message, [
                'checked_in' => true,
                'points_awarded' => $result['awarded'],
                'capped' => $result['capped'],
                'balance' => $this->points->balance($user),
                'daily_used' => $this->points->dailyUsed($user),
                'daily_cap' => $result['daily_cap'],
                'streak' => $this->streak($user->id),
            ]);
        } catch (QueryException $e) {
            DB::rollBack();

            if ($e->getCode() === '23000') {
                return ApiResponse::error('Kamu sudah check-in hari ini', 409);
            }

            report($e);
            return ApiResponse::error('Gagal menyimpan check-in', 500);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return ApiResponse::error(
                $e->getMessage() ?: 'Gagal check-in',
                $e->getCode() ?: 500
            );
        }
    }

    /**
     * Jumlah hari berturut-turut. Kalau belum check-in hari ini,
     * streak dihitung dari kemarin supaya kartu tidak tampak reset.
     */
    private function streak(int $userId): int
    {
        $dates = DailyCheckin::where('user_public_id', $userId)
            ->where('checkin_date', '>=', now()->subDays(60)->toDateString())
            ->orderByDesc('checkin_date')
            ->pluck('checkin_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        $cursor = now()->startOfDay();

        if (!in_array($cursor->toDateString(), $dates, true)) {
            $cursor->subDay();
        }

        $streak = 0;

        foreach ($dates as $date) {
            if ($date === $cursor->toDateString()) {
                $streak++;
                $cursor->subDay();
                continue;
            }

            if ($date < $cursor->toDateString()) {
                break;
            }
        }

        return $streak;
    }
}
