<?php

namespace App\Services\Booking;

use App\Models\BookingService;
use App\Models\PointTransaction;
use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use App\Services\PointService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Point untuk servis tepat waktu di dealer.
 *
 * Aturan (Pitch hal. 12, keputusan pemilik produk):
 * - hanya booking dealer (bukan SKY);
 * - status selesai done/completed, dan tanggal selesai <= tanggal booking;
 * - 300 Point per servis, masuk batas aktivitas harian;
 * - maksimal 4 kali per tahun kalender; servis ke-5 di tahun yang sama tidak dapat Point;
 * - idempoten per booking lewat points_awarded_at + idempotency key booking_service:{id}.
 */
class BookingOnTimePointService
{
    public function __construct(private readonly PointService $points)
    {
    }

    /**
     * @return array{awarded:int, capped:bool, duplicate:bool, reason:?string, balance:int}
     */
    public function awardIfEligible(BookingService $booking): array
    {
        $run = function () use ($booking) {
            /** @var BookingService|null $locked */
            $locked = BookingService::whereKey($booking->id)->lockForUpdate()->first();

            if (! $locked) {
                return $this->emptyResult('not_found');
            }

            if ($locked->points_awarded_at) {
                return $this->emptyResult('already_awarded');
            }

            if (($locked->type ?: 'dealer') !== 'dealer') {
                return $this->emptyResult('not_dealer');
            }

            if (! in_array($locked->status, ['done', 'completed'], true)) {
                return $this->emptyResult('not_completed');
            }

            if (! $locked->completed_at || ! $locked->tanggal) {
                return $this->emptyResult('no_completion_date');
            }

            $completedDate = Carbon::parse($locked->completed_at)->startOfDay();
            $bookingDate = Carbon::parse($locked->tanggal)->startOfDay();

            // Tepat waktu = selesai pada atau sebelum tanggal booking.
            if ($completedDate->gt($bookingDate)) {
                return $this->emptyResult('late');
            }

            $user = UserPublic::find($locked->user_id);

            if (! $user) {
                return $this->emptyResult('no_user');
            }

            // Kunci profil agar dua booking selesai bersamaan tidak lolos batas tahunan.
            UserPublicProfile::where('user_public_id', $user->id)->lockForUpdate()->first();

            $maxPerYear = (int) config('points.rules.service_ontime.max_per_year', 4);
            $year = $completedDate->year;

            $usedThisYear = PointTransaction::where('user_public_id', $user->id)
                ->where('rule_key', PointService::RULE_SERVICE_ONTIME)
                ->where('type', 'earn')
                ->whereIn('status', ['active', 'pending'])
                ->whereYear('created_at', $year)
                ->count();

            if ($maxPerYear > 0 && $usedThisYear >= $maxPerYear) {
                return $this->emptyResult('annual_cap');
            }

            $result = $this->points->award(
                $user,
                (int) config('points.rules.service_ontime.points', 300),
                PointService::RULE_SERVICE_ONTIME,
                [
                    'source' => $locked,
                    'idempotency_key' => 'booking_service:' . $locked->id,
                    'count_toward_cap' => true,
                    'title' => 'Servis tepat waktu',
                    'note' => 'Servis tepat waktu di dealer (' . $locked->booking_id . ')',
                ]
            );

            if ($result['awarded'] > 0) {
                $locked->forceFill(['points_awarded_at' => now()])->saveQuietly();
            }

            $reason = null;
            if ($result['awarded'] <= 0) {
                $reason = $result['duplicate'] ? 'duplicate' : ($result['capped'] ? 'daily_cap' : null);
            }

            return [
                'awarded' => $result['awarded'],
                'capped' => $result['capped'],
                'duplicate' => $result['duplicate'],
                'reason' => $reason,
                'balance' => $result['balance'],
            ];
        };

        return DB::transactionLevel() > 0 ? $run() : DB::transaction($run);
    }

    /**
     * @return array{awarded:int, capped:bool, duplicate:bool, reason:?string, balance:int}
     */
    private function emptyResult(string $reason): array
    {
        return [
            'awarded' => 0,
            'capped' => false,
            'duplicate' => false,
            'reason' => $reason,
            'balance' => 0,
        ];
    }
}
