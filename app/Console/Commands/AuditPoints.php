<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\PointTransaction;
use App\Models\UserPublicProfile;
use Illuminate\Console\Command;

class AuditPoints extends Command
{
    protected $signature = 'points:audit
                            {--user= : Batasi ke user_public_id tertentu}';

    protected $description = 'Audit read-only: saldo profil vs ledger vs sisa lot, activity log yatim, lot kedaluwarsa tertunda';

    public function handle(): int
    {
        $userId = $this->option('user');
        $userId = $userId !== null ? (int) $userId : null;
        $issues = 0;

        $this->info('=== 1. Saldo profil vs ledger vs sisa lot ===');
        $profiles = UserPublicProfile::query()
            ->when($userId !== null, fn ($query) => $query->where('user_public_id', $userId))
            ->orderBy('user_public_id')
            ->get(['user_public_id', 'total_points', 'lifetime_points']);

        $mismatch = 0;
        foreach ($profiles as $profile) {
            $ledgerSum = (int) PointTransaction::where('user_public_id', $profile->user_public_id)->sum('points');
            $lotSum = (int) PointTransaction::where('user_public_id', $profile->user_public_id)
                ->where('type', 'earn')
                ->where('status', 'active')
                ->where('remaining_points', '>', 0)
                ->sum('remaining_points');
            $total = (int) $profile->total_points;

            if ($total !== $ledgerSum || $total !== $lotSum) {
                $mismatch++;
                $this->line(sprintf(
                    'MISMATCH user %d: profil %d | ledger %d | sisa lot %d',
                    $profile->user_public_id,
                    $total,
                    $ledgerSum,
                    $lotSum
                ));
            }
        }
        if ($mismatch === 0) {
            $this->info('OK — semua saldo profil cocok dengan ledger dan sisa lot.');
        } else {
            $issues += $mismatch;
        }

        $this->info('');
        $this->info('=== 2. Activity log yatim (source PointTransaction tidak ada) ===');
        $orphanQuery = ActivityLog::query()
            ->where('source_type', PointTransaction::class)
            ->whereNotIn('source_id', PointTransaction::query()->select('id'))
            ->when($userId !== null, fn ($query) => $query->where('user_public_id', $userId));
        $orphanCount = (clone $orphanQuery)->count();
        if ($orphanCount > 0) {
            $issues += $orphanCount;
            $this->line('Jumlah activity log yatim: ' . $orphanCount);
            foreach ((clone $orphanQuery)->orderBy('id')->limit(10)->get(['id', 'user_public_id', 'title', 'points']) as $row) {
                $this->line(sprintf(
                    '  log #%d user %d %s (%+d)',
                    $row->id,
                    $row->user_public_id,
                    $row->title,
                    (int) $row->points
                ));
            }
        } else {
            $this->info('OK — tidak ada activity log yatim.');
        }

        $this->info('');
        $this->info('=== 3. Lot kedaluwarsa belum diproses ===');
        $dueQuery = PointTransaction::query()
            ->where('type', 'earn')
            ->where('status', 'active')
            ->where('remaining_points', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->when($userId !== null, fn ($query) => $query->where('user_public_id', $userId));
        $dueCount = (clone $dueQuery)->count();
        if ($dueCount > 0) {
            $issues += $dueCount;
            $this->line('Jumlah lot kedaluwarsa belum diproses: ' . $dueCount);
            foreach ((clone $dueQuery)->orderBy('id')->limit(10)->get(['id', 'user_public_id', 'remaining_points', 'expires_at']) as $lot) {
                $this->line(sprintf(
                    '  lot #%d user %d sisa %d Point (expired %s)',
                    $lot->id,
                    $lot->user_public_id,
                    (int) $lot->remaining_points,
                    optional($lot->expires_at)->format('d/m/Y')
                ));
            }
            $this->line('Jalankan: php artisan points:expire');
        } else {
            $this->info('OK — tidak ada lot kedaluwarsa yang tertunda.');
        }

        $this->info('');
        $this->info($issues === 0 ? 'HASIL: tidak ada masalah audit.' : 'HASIL: ditemukan ' . $issues . ' masalah audit.');

        return $issues === 0 ? 0 : 1;
    }
}
