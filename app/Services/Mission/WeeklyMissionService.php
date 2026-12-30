<?php

namespace App\Services\Mission;

use App\Models\CulinaryReviewMenu;
use App\Models\DailyCheckin;
use App\Models\PointTransaction;
use App\Models\ReceiptTransaction;
use App\Models\UserPublic;
use App\Services\PointService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Misi mingguan THETA.
 *
 * Periode Senin 00.00 s.d. Minggu 23.59 WIB. Progres dihitung langsung dari
 * tabel aksi nyata; tidak perlu tabel misi atau cron reset. Point masuk
 * otomatis saat target tercapai, dengan idempotency per misi per minggu.
 */
class WeeklyMissionService
{
    public function __construct(private readonly PointService $points)
    {
    }

    /**
     * Data misi minggu berjalan untuk ditampilkan di tab Misi.
     *
     * @return array<string, mixed>
     */
    public function weeklyMissions(UserPublic $user): array
    {
        $week = $this->resolveWeek($user);

        return [
            'week_start' => $week['start']->toDateString(),
            'week_end' => $week['end']->toDateString(),
            'label' => $this->weekLabel($week['start'], $week['end']),
            'missions' => array_map(fn (array $mission) => [
                'key' => $mission['key'],
                'title' => $mission['title'],
                'description' => $mission['description'],
                'target' => $mission['target'],
                'progress' => $mission['progress'],
                'done' => $mission['done'],
                'points' => $mission['points'],
                'rewarded' => $mission['rewarded'],
                'rewarded_at' => $mission['rewarded_at'],
            ], $week['missions']),
        ];
    }

    /**
     * Beri Point untuk misi minggu ini yang sudah memenuhi target.
     *
     * @return array{awarded:int, capped:bool}
     */
    public function awardIfEligible(UserPublic $user): array
    {
        $week = $this->resolveWeek($user);
        $awarded = 0;
        $capped = false;

        foreach ($week['missions'] as $mission) {
            if (! $mission['done'] || $mission['rewarded'] || $mission['points'] <= 0) {
                continue;
            }

            $round = $mission['award_count'] + 1;
            $key = 'weekly_mission:' . $week['week_key'] . ':' . $mission['key']
                . ':' . $user->id . ':' . $round;

            try {
                $result = $this->points->award($user, $mission['points'], PointService::RULE_WEEKLY_MISSION, [
                    'source' => $user,
                    'idempotency_key' => $key,
                    'count_toward_cap' => true,
                    'title' => $mission['title'],
                    'note' => 'Misi mingguan ' . $week['label'],
                    'activity_type' => 'Misi',
                ]);

                $awarded += (int) $result['awarded'];
                $capped = $capped || (bool) $result['capped'];
            } catch (\Throwable $e) {
                Log::warning('Gagal memberi Point misi mingguan', [
                    'user_id' => $user->id,
                    'mission' => $mission['key'],
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return [
            'awarded' => $awarded,
            'capped' => $capped,
        ];
    }

    /**
     * Tarik kembali Point misi yang sudah masuk bila progres turun di bawah
     * target (mis. ulasan kuliner yang sudah disetujui kemudian ditolak).
     *
     * @return array{reversed:int}
     */
    public function reverseIfIneligible(UserPublic $user): array
    {
        $week = $this->resolveWeek($user);
        $reversed = 0;

        foreach ($week['missions'] as $mission) {
            if ($mission['done'] || ! $mission['rewarded'] || ! $mission['active_round']) {
                continue;
            }

            $points = (int) ($mission['award_points'] ?? 0);

            if ($points <= 0) {
                continue;
            }

            try {
                $result = $this->points->reverse($user, $points, [
                    'idempotency_key' => 'weekly_mission_reverse:' . $week['week_key']
                        . ':' . $mission['key'] . ':' . $user->id . ':' . $mission['active_round'],
                    'target_transaction_id' => $mission['award_transaction_id'] ?? null,
                    'rule_key' => PointService::RULE_WEEKLY_MISSION,
                    'title' => 'Pembatalan Point misi mingguan',
                    'note' => 'Misi mingguan tidak lagi memenuhi target: ' . $mission['title'],
                    'activity_type' => 'Misi',
                ]);

                $reversed += (int) $result['reversed'];
            } catch (\Throwable $e) {
                Log::warning('Gagal membatalkan Point misi mingguan', [
                    'user_id' => $user->id,
                    'mission' => $mission['key'],
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return [
            'reversed' => $reversed,
        ];
    }

    /**
     * @return array{start:Carbon, end:Carbon, week_key:string, missions:array<int, array<string, mixed>>}
     */
    private function resolveWeek(UserPublic $user): array
    {
        $start = now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $end = $start->copy()->addDays(6)->endOfDay();
        $weekKey = $start->toDateString();

        $ledger = $this->ledgerForWeek($user, $weekKey);
        $missions = [];

        foreach ((array) config('points.weekly_missions', []) as $definition) {
            $key = trim((string) ($definition['key'] ?? ''));

            if ($key === '') {
                continue;
            }

            $target = max(1, (int) ($definition['target'] ?? 1));
            $rawProgress = $this->metricProgress(
                (string) ($definition['metric'] ?? ''),
                $user,
                $start,
                $end
            );
            $progress = min($rawProgress, $target);
            $done = $rawProgress >= $target;

            $entry = $ledger[$key] ?? ['awards' => [], 'reversals' => []];
            $activeAward = $this->activeAward($entry);
            $activeRound = $activeAward ? $this->roundOf($entry, $activeAward) : null;

            $missions[] = [
                'key' => $key,
                'title' => (string) ($definition['title'] ?? $key),
                'description' => (string) ($definition['description'] ?? ''),
                'target' => $target,
                'progress' => $progress,
                'done' => $done,
                'points' => max(0, (int) ($definition['points'] ?? 25)),
                'rewarded' => $activeAward !== null,
                'rewarded_at' => $activeAward?->created_at?->format('d/m/Y H:i'),
                'active_round' => $activeRound,
                'award_count' => count($entry['awards']),
                'award_points' => $activeAward ? (int) $activeAward->points : 0,
                'award_transaction_id' => $activeAward?->id,
            ];
        }

        return [
            'start' => $start,
            'end' => $end,
            'week_key' => $weekKey,
            'label' => $this->weekLabel($start, $end),
            'missions' => $missions,
        ];
    }

    private function metricProgress(string $metric, UserPublic $user, Carbon $start, Carbon $end): int
    {
        return match ($metric) {
            'culinary_review_menus' => CulinaryReviewMenu::query()
                ->whereHas('review', function ($query) use ($user, $start, $end) {
                    $query->where('user_public_id', $user->id)
                        ->where('status', 'approved')
                        ->whereBetween('moderated_at', [$start, $end]);
                })
                ->count(),

            // Misi "Belanja di Theta Mart": transaksi QR Code Struk kasir
            // (merchant internal/unit grup) minimal Rp 50.000 yang terkonfirmasi.
            'receipt_transaction_confirmed', 'store_order_completed' => ReceiptTransaction::query()
                ->where('user_public_id', $user->id)
                ->where('status', ReceiptTransaction::STATUS_CONFIRMED)
                ->where('total_belanja', '>=', 50000)
                ->whereBetween('confirmed_at', [$start, $end])
                ->whereHas('merchant', fn ($query) => $query->where('is_internal', true))
                ->count(),

            'daily_checkin_days' => (int) DailyCheckin::query()
                ->where('user_public_id', $user->id)
                ->whereBetween('checkin_date', [$start->toDateString(), $end->toDateString()])
                ->distinct()
                ->count('checkin_date'),

            default => 0,
        };
    }

    /**
     * Kumpulkan transaksi Point misi mingguan untuk satu user & satu minggu.
     *
     * @return array<string, array{awards:array<int, PointTransaction>, reversals:array<int, bool>}>
     */
    private function ledgerForWeek(UserPublic $user, string $weekKey): array
    {
        $prefixAward = 'weekly_mission:' . $weekKey . ':';
        $prefixReverse = 'weekly_mission_reverse:' . $weekKey . ':';

        $rows = PointTransaction::query()
            ->where('user_public_id', $user->id)
            ->where(function ($query) use ($prefixAward, $prefixReverse) {
                $query->where('idempotency_key', 'like', $prefixAward . '%')
                    ->orWhere('idempotency_key', 'like', $prefixReverse . '%');
            })
            ->orderBy('id')
            ->get();

        $pattern = '/^weekly_mission(_reverse)?:' . preg_quote($weekKey, '/') . ':(.+):(\d+):(\d+)$/';
        $ledger = [];

        foreach ($rows as $row) {
            if (! preg_match($pattern, (string) $row->idempotency_key, $matches)) {
                continue;
            }

            $isReverse = $matches[1] === '_reverse';
            $missionKey = $matches[2];
            $rowUserId = (int) $matches[3];
            $round = (int) $matches[4];

            if ($rowUserId !== (int) $user->id) {
                continue;
            }

            $ledger[$missionKey] = $ledger[$missionKey] ?? ['awards' => [], 'reversals' => []];

            if ($isReverse) {
                if ((int) $row->points < 0) {
                    $ledger[$missionKey]['reversals'][$round] = true;
                }
            } elseif ($row->type === 'earn' && (int) $row->points > 0) {
                $ledger[$missionKey]['awards'][$round] = $row;
            }
        }

        return $ledger;
    }

    /**
     * @param  array{awards:array<int, PointTransaction>, reversals:array<int, bool>}  $entry
     */
    private function activeAward(array $entry): ?PointTransaction
    {
        $awards = $entry['awards'] ?? [];
        $reversals = $entry['reversals'] ?? [];
        krsort($awards);

        foreach ($awards as $round => $transaction) {
            if (empty($reversals[$round])) {
                return $transaction;
            }
        }

        return null;
    }

    /**
     * @param  array{awards:array<int, PointTransaction>, reversals:array<int, bool>}  $entry
     */
    private function roundOf(array $entry, PointTransaction $transaction): ?int
    {
        foreach (($entry['awards'] ?? []) as $round => $award) {
            if ($award->id === $transaction->id) {
                return (int) $round;
            }
        }

        return null;
    }

    private function weekLabel(Carbon $start, Carbon $end): string
    {
        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        if ($start->month === $end->month && $start->year === $end->year) {
            return $start->day . '–' . $end->day . ' ' . $months[$end->month] . ' ' . $end->year;
        }

        if ($start->year === $end->year) {
            return $start->day . ' ' . $months[$start->month] . '–'
                . $end->day . ' ' . $months[$end->month] . ' ' . $end->year;
        }

        return $start->day . ' ' . $months[$start->month] . ' ' . $start->year . '–'
            . $end->day . ' ' . $months[$end->month] . ' ' . $end->year;
    }
}
