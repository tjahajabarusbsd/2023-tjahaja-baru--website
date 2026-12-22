<?php

namespace App\Services;

use App\Models\CulinaryMenuItem;
use App\Models\CulinaryPlace;
use App\Models\CulinaryReview;
use App\Models\Notification;
use App\Models\PointTransaction;
use App\Services\Mission\WeeklyMissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Moderasi ulasan kuliner: penyambungan menu, perhitungan ulang peringkat,
 * dan pemberian/pembatalan Point.
 *
 * Dipanggil otomatis dari event `updated` pada CulinaryReview saat status
 * berubah (Backpack mengubah kolom status).
 */
class CulinaryModerationService
{
    public function __construct(
        private readonly PointService $points,
        private readonly WeeklyMissionService $weeklyMissions
    ) {
    }

    public function handle(CulinaryReview $review): void
    {
        $this->markModerated($review);

        if ($review->status === 'approved') {
            $this->approve($review);
        } elseif ($review->status === 'rejected') {
            $this->reject($review);
        }
    }

    public function approve(CulinaryReview $review): void
    {
        DB::transaction(function () use ($review) {
            $touchedMenuIds = $this->ensureMenus($review);

            if ($review->points_awarded <= 0) {
                $this->awardPoints($review);
            }

            $review->place?->refreshRatings();
            $review->place?->refreshMenuCount();

            foreach ($touchedMenuIds as $menuId) {
                CulinaryMenuItem::find($menuId)?->refreshRatings();
            }

            $this->awardWeeklyMissions($review);
        });

        Notification::create([
            'user_public_id' => $review->user_public_id,
            'source_type' => CulinaryReview::class,
            'source_id' => $review->id,
            'category' => 'Kuliner',
            'title' => 'Ulasan kuliner disetujui',
            'description' => ($review->points_awarded > 0
                    ? '+' . $review->points_awarded . ' Point masuk. '
                    : '')
                . 'Ulasan Anda di ' . ($review->place?->name ?? 'tempat kuliner') . ' sudah tayang.',
            'is_read' => false,
        ]);
    }

    public function reject(CulinaryReview $review): void
    {
        DB::transaction(function () use ($review) {
            if ($review->points_awarded > 0) {
                $this->reversePoints($review);
            }

            $review->place?->refreshRatings();

            $this->reverseWeeklyMissions($review);
        });

        Notification::create([
            'user_public_id' => $review->user_public_id,
            'source_type' => CulinaryReview::class,
            'source_id' => $review->id,
            'category' => 'Kuliner',
            'title' => 'Ulasan kuliner ditolak',
            'description' => 'Ulasan Anda di ' . ($review->place?->name ?? 'tempat kuliner')
                . ' ditolak' . ($review->reject_reason ? ': ' . $review->reject_reason : '.'),
            'is_read' => false,
        ]);
    }

    /** Pembatalan Point saat ulasan yang sudah disetujui dihapus admin. */
    public function reverseIfAwarded(CulinaryReview $review): void
    {
        if ($review->points_awarded > 0) {
            $this->reversePoints($review);
            $review->place?->refreshRatings();
        }
    }

    private function awardWeeklyMissions(CulinaryReview $review): void
    {
        try {
            if ($review->user) {
                $this->weeklyMissions->awardIfEligible($review->user);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal memberi Point misi mingguan dari ulasan kuliner', [
                'review_id' => $review->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function reverseWeeklyMissions(CulinaryReview $review): void
    {
        try {
            if ($review->user) {
                $this->weeklyMissions->reverseIfIneligible($review->user);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membatalkan Point misi mingguan dari ulasan kuliner', [
                'review_id' => $review->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function markModerated(CulinaryReview $review): void
    {
        $adminId = function_exists('backpack_user') ? optional(backpack_user())->getKey() : null;

        try {
            $review->forceFill([
                'moderated_at' => now(),
                'moderated_by' => $adminId,
            ])->saveQuietly();
        } catch (\Throwable $e) {
            // Jejak moderator tidak boleh menggagalkan approve/reject.
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat moderator ulasan kuliner', [
                'review_id' => $review->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Sambungkan menu ulasan ke katalog: pakai yang ada, buat baru bila belum,
     * dan perbarui harga terverifikasi.
     *
     * @return array<int, int> id menu yang tersentuh
     */
    private function ensureMenus(CulinaryReview $review): array
    {
        $touched = [];

        foreach ($review->menus as $row) {
            $item = $row->menu_item_id
                ? CulinaryMenuItem::find($row->menu_item_id)
                : CulinaryMenuItem::query()
                    ->where('place_id', $review->place_id)
                    ->where('name_key', $row->menu_name_key)
                    ->first();

            if (! $item) {
                $item = CulinaryMenuItem::create([
                    'place_id' => $review->place_id,
                    'name' => $row->menu_name,
                    'name_key' => $row->menu_name_key,
                    'price' => $row->price,
                    'price_verified_at' => $row->price !== null ? now() : null,
                    'is_active' => true,
                    'is_verified' => true,
                ]);
            } elseif ($row->price !== null && (int) $item->price !== (int) $row->price) {
                $item->forceFill([
                    'price' => $row->price,
                    'price_verified_at' => now(),
                ])->saveQuietly();
            }

            if ((int) $row->menu_item_id !== (int) $item->id) {
                $row->forceFill(['menu_item_id' => $item->id])->saveQuietly();
            }

            $touched[$item->id] = $item->id;
        }

        return array_values($touched);
    }

    private function awardPoints(CulinaryReview $review): void
    {
        $user = $review->user;

        if (! $user) {
            return;
        }

        $estimate = $review->pointEstimate();

        if ($estimate <= 0) {
            return;
        }

        // Ronde ke berapa untuk ulasan ini (mendukung approve ulang setelah ditolak).
        $round = PointTransaction::where('source_type', CulinaryReview::class)
            ->where('source_id', $review->id)
            ->count() + 1;

        $result = $this->points->award($user, $estimate, CulinaryReview::RULE_KEY, [
            'source' => $review,
            'idempotency_key' => 'culinary_review:' . $review->id . ':' . $round,
            'count_toward_cap' => true,
            'title' => 'Ulasan kuliner berstruk',
            'note' => 'Ulasan di ' . ($review->place?->name ?? '-'),
            'activity_type' => 'Kuliner',
        ]);

        $awarded = (int) $result['awarded'];

        // Rincian poin per menu (audit): menu pertama 50, sisanya 10, foto +10.
        $menuIndex = 0;
        foreach ($review->menus as $row) {
            $points = $menuIndex === 0
                ? (int) config('culinary.points.base')
                : (int) config('culinary.points.extra_menu');

            if (filled($row->photo_path)) {
                $points += (int) config('culinary.points.photo');
            }

            $row->forceFill(['points' => $points])->saveQuietly();
            $menuIndex++;
        }

        $review->forceFill([
            'points_awarded' => $awarded,
            'points_awarded_at' => $awarded > 0 ? now() : null,
        ])->saveQuietly();
    }

    private function reversePoints(CulinaryReview $review): void
    {
        // Ronde pembatalan ke berapa: approve ulang setelah ditolak harus bisa
        // dibatalkan lagi tanpa bertabrakan dengan idempotency key sebelumnya.
        $round = PointTransaction::where('source_type', CulinaryReview::class)
            ->where('source_id', $review->id)
            ->where('rule_key', 'adjustment')
            ->count() + 1;

        $sourceTransaction = PointTransaction::where('source_type', CulinaryReview::class)
            ->where('source_id', $review->id)
            ->where('type', 'earn')
            ->latest('id')
            ->first();

        $this->points->reverse($review->user, (int) $review->points_awarded, [
            'source' => $review,
            'target_transaction_id' => $sourceTransaction?->id,
            'idempotency_key' => 'culinary_review_reverse:' . $review->id . ':' . $round,
            'title' => 'Pembatalan Point ulasan kuliner',
        ]);

        $review->forceFill([
            'points_awarded' => 0,
            'points_awarded_at' => null,
        ])->saveQuietly();
    }
}
