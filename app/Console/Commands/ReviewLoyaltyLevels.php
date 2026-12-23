<?php

namespace App\Console\Commands;

use App\Models\UserLoyaltyState;
use App\Models\UserPublic;
use App\Services\Loyalty\LoyaltyLevelService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReviewLoyaltyLevels extends Command
{
    protected $signature = 'loyalty:review
                            {--user= : Batasi ke user_public_id tertentu}';

    protected $description = 'Evaluasi review level 12 bulan dan kirim peringatan H-60/H-30';

    public function handle(LoyaltyLevelService $levels): int
    {
        $userId = $this->option('user');
        $userId = $userId !== null ? (int) $userId : null;

        $checked = 0;
        $extended = 0;
        $downgraded = 0;
        $warnings = 0;

        UserLoyaltyState::query()
            ->when($userId !== null, fn ($query) => $query->where('user_public_id', $userId))
            ->chunkById(200, function ($states) use ($levels, &$checked, &$extended, &$downgraded, &$warnings) {
                foreach ($states as $state) {
                    $user = UserPublic::find($state->user_public_id);

                    if (! $user) {
                        continue;
                    }

                    $checked++;

                    try {
                        $review = $levels->reviewIfDue($user);

                        if (($review['action'] ?? null) === 'review_extended') {
                            $extended++;
                        } elseif (($review['action'] ?? null) === 'downgrade') {
                            $downgraded++;
                        }

                        $sent = $levels->sendWarningsIfDue($user);
                        $warnings += count($sent);
                    } catch (\Throwable $e) {
                        Log::warning('Gagal memproses review level loyalitas', [
                            'user_id' => $user->id,
                            'message' => $e->getMessage(),
                        ]);
                        $this->warn('User ' . $user->id . ': ' . $e->getMessage());
                    }
                }
            });

        $this->info(sprintf(
            'Review level selesai: %d dicek, %d diperpanjang, %d turun level, %d peringatan terkirim.',
            $checked,
            $extended,
            $downgraded,
            $warnings
        ));

        return 0;
    }
}
