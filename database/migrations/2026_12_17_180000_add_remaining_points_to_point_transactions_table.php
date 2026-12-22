<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan sisa Point per lot (transaksi earn) untuk kedaluwarsa FIFO.
 *
 * Backfill berjalan sekali saat migrasi: setiap transaksi positif aktif menjadi
 * lot, lalu transaksi negatif (redeem/adjustment) memotong lot secara FIFO.
 * Data lama yang selisih dengan profil tidak diubah—dicek dengan points:audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('point_transactions', function (Blueprint $table) {
            $table->unsignedInteger('remaining_points')->default(0)->after('points');
            $table->index(['user_public_id', 'type', 'status', 'expires_at'], 'point_transactions_user_lot_idx');
        });

        $this->backfillRemainingPoints();
    }

    public function down(): void
    {
        Schema::table('point_transactions', function (Blueprint $table) {
            $table->dropIndex('point_transactions_user_lot_idx');
            $table->dropColumn('remaining_points');
        });
    }

    private function backfillRemainingPoints(): void
    {
        $userIds = DB::table('point_transactions')
            ->distinct()
            ->pluck('user_public_id');

        foreach ($userIds as $userId) {
            $rows = DB::table('point_transactions')
                ->where('user_public_id', $userId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id', 'type', 'status', 'points', 'expires_at']);

            /** @var array<int, array{id:int, remaining:int}> $lots */
            $lots = [];
            $remainingById = [];

            foreach ($rows as $row) {
                $points = (int) $row->points;

                if ($points > 0 && $row->status === 'active') {
                    $lots[] = ['id' => (int) $row->id, 'remaining' => $points];
                    continue;
                }

                if ($points >= 0) {
                    continue;
                }

                $toConsume = abs($points);
                foreach ($lots as $index => $lot) {
                    if ($toConsume <= 0) {
                        break;
                    }
                    if ($lot['remaining'] <= 0) {
                        continue;
                    }

                    $take = min($lot['remaining'], $toConsume);
                    $lots[$index]['remaining'] -= $take;
                    $toConsume -= $take;
                }
            }

            foreach ($lots as $lot) {
                $remainingById[$lot['id']] = $lot['remaining'];
            }

            foreach ($remainingById as $id => $remaining) {
                DB::table('point_transactions')
                    ->where('id', $id)
                    ->update(['remaining_points' => $remaining]);
            }
        }
    }
};
