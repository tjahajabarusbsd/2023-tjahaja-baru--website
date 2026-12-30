<?php

namespace App\Services\Account;

use App\Models\NomorRangka;
use App\Models\PointTransaction;
use App\Models\UserPublic;
use App\Services\PointService;
use Illuminate\Support\Facades\DB;

/**
 * Misi sekali: lengkapi profil (tanpa foto) + tambah motor = 200 Point.
 *
 * Profil dianggap lengkap bila nama, tanggal lahir, dan jenis kelamin terisi.
 * Motor dianggap ada bila user punya minimal satu nomor rangka berstatus verified
 * (motor pending/rejected belum berhak atas 200 Point).
 */
class ProfileCompletionPointService
{
    public function __construct(private readonly PointService $points)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function mission(UserPublic $user): array
    {
        $profile = $user->profile;

        $profileDone = trim((string) $user->name) !== ''
            && $profile
            && ! empty($profile->tgl_lahir)
            && in_array($profile->jenis_kelamin, ['L', 'P'], true);

        $motorDone = NomorRangka::where('user_public_id', $user->id)
            ->where('status_verifikasi', 'verified')
            ->exists();

        $tx = PointTransaction::where('idempotency_key', $this->idempotencyKey($user))
            ->orderBy('id')
            ->first();

        $points = (int) config('points.rules.profile_complete.points', 200);

        return [
            'key' => 'profile_complete',
            'title' => 'Lengkapi profil + tambah motor',
            'description' => 'Sekali saja · +' . $points . ' Point',
            'points' => $points,
            'kind' => 'once',
            'completed' => $profileDone && $motorDone,
            'rewarded' => $tx !== null,
            'rewarded_at' => $tx && $tx->created_at ? $tx->created_at->format('d/m/Y H:i') : null,
            'steps' => [
                ['key' => 'profile', 'label' => 'Lengkapi profil', 'done' => (bool) $profileDone],
                ['key' => 'motor', 'label' => 'Tambah motor terverifikasi', 'done' => (bool) $motorDone],
            ],
        ];
    }

    /**
     * @return array{awarded:int, capped:bool, duplicate:bool, reason:?string, balance:int}
     */
    public function awardIfEligible(UserPublic $user): array
    {
        $run = function () use ($user) {
            $mission = $this->mission($user);

            if (! $mission['completed']) {
                return $this->emptyResult('incomplete');
            }

            if ($mission['rewarded']) {
                return $this->emptyResult('already_awarded');
            }

            $result = $this->points->award(
                $user,
                (int) config('points.rules.profile_complete.points', 200),
                PointService::RULE_PROFILE_COMPLETE,
                [
                    'source' => $user,
                    'idempotency_key' => $this->idempotencyKey($user),
                    'count_toward_cap' => true,
                    'title' => 'Lengkapi profil + tambah motor',
                    'note' => 'Profil lengkap dan motor terdaftar',
                ]
            );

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

    private function idempotencyKey(UserPublic $user): string
    {
        return 'profile_complete:' . $user->id;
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
