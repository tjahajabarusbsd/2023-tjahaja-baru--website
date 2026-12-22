<?php

namespace App\Console\Commands;

use App\Services\Point\PointExpiryService;
use Illuminate\Console\Command;

class SendPointExpiryReminders extends Command
{
    protected $signature = 'points:expire-reminder
                            {--user= : Batasi ke user_public_id tertentu}';

    protected $description = 'Kirim pengingat Point yang akan hangus (H-30 dan H-7)';

    public function handle(PointExpiryService $expiryService): int
    {
        $userId = $this->option('user');
        $sent = $expiryService->sendDueReminders($userId !== null ? (int) $userId : null);

        if ($sent === []) {
            $this->info('Tidak ada pengingat kedaluwarsa Point yang jatuh tempo.');

            return 0;
        }

        foreach ($sent as $item) {
            $this->info(sprintf(
                'Pengingat H-%d terkirim | user %d | %d Point hangus %s',
                $item['stage'],
                $item['user_public_id'],
                $item['points'],
                $item['expiry_date']
            ));
        }

        $this->info('Total pengingat terkirim: ' . count($sent));

        return 0;
    }
}
