<?php

namespace App\Console\Commands;

use App\Models\UserPublic;
use App\Services\Loyalty\LoyaltyLevelService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class InitLoyaltyStates extends Command
{
    protected $signature = 'loyalty:init
                            {--user= : Batasi ke user_public_id tertentu}';

    protected $description = 'Buat/segarkan state level loyalitas untuk user (idempoten)';

    public function handle(LoyaltyLevelService $levels): int
    {
        $userId = $this->option('user');
        $userId = $userId !== null ? (int) $userId : null;

        $created = 0;
        $upgraded = 0;
        $unchanged = 0;

        UserPublic::query()
            ->when($userId !== null, fn ($query) => $query->whereKey($userId))
            ->chunkById(200, function ($users) use ($levels, &$created, &$upgraded, &$unchanged) {
                foreach ($users as $user) {
                    try {
                        $result = $levels->evaluate($user, 'init');

                        if ($result['created']) {
                            $created++;
                        } elseif ($result['upgraded']) {
                            $upgraded++;
                        } else {
                            $unchanged++;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Gagal membuat state level loyalitas', [
                            'user_id' => $user->id,
                            'message' => $e->getMessage(),
                        ]);
                        $this->warn('User ' . $user->id . ': ' . $e->getMessage());
                    }
                }
            });

        $this->info(sprintf(
            'State level selesai: %d dibuat, %d naik level, %d tetap.',
            $created,
            $upgraded,
            $unchanged
        ));

        return 0;
    }
}
