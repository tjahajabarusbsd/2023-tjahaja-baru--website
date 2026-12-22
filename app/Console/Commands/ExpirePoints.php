<?php

namespace App\Console\Commands;

use App\Services\Point\PointExpiryService;
use Illuminate\Console\Command;

class ExpirePoints extends Command
{
    protected $signature = 'points:expire
                            {--user= : Batasi ke user_public_id tertentu}';

    protected $description = 'Hanguskan sisa Point yang sudah melewati masa berlaku 12 bulan';

    public function handle(PointExpiryService $expiryService): int
    {
        $userId = $this->option('user');
        $expired = $expiryService->expireDue($userId !== null ? (int) $userId : null);

        if ($expired === []) {
            $this->info('Tidak ada Point kedaluwarsa yang diproses.');

            return 0;
        }

        foreach ($expired as $item) {
            $this->info(sprintf(
                'Point kedaluwarsa: %d Point | user %d | lot #%d | transaksi #%d',
                $item['points'],
                $item['user_public_id'],
                $item['lot_id'],
                $item['transaction_id']
            ));
        }

        $this->info('Total lot diproses: ' . count($expired));

        return 0;
    }
}
