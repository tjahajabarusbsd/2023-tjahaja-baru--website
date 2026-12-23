<?php

namespace App\Services\Loyalty;

use App\Models\DailyDeal;
use App\Models\DailyDealSetting;
use App\Models\UserPublic;
use Carbon\Carbon;

/**
 * Memilih deal harian yang tampil di Beranda.
 *
 * - Hanya deal aktif yang periodenya mencakup hari ini.
 * - Umum tampil untuk semua; khusus_silver hanya untuk level Silver ke atas.
 * - Acak stabil per hari: urutan deterministik dari tanggal + jenis akses.
 * - Jumlah tampil satu angka total dari daily_deal_settings.display_limit.
 */
class DailyDealService
{
    public const DEFAULT_DISPLAY_LIMIT = 3;
    public const MIN_DISPLAY_LIMIT = 1;
    public const MAX_DISPLAY_LIMIT = 20;

    public function __construct(private readonly LoyaltyLevelService $levels)
    {
    }

    public function displayLimit(): int
    {
        $limit = (int) (DailyDealSetting::query()->orderBy('id')->value('display_limit')
            ?? self::DEFAULT_DISPLAY_LIMIT);

        return max(self::MIN_DISPLAY_LIMIT, min(self::MAX_DISPLAY_LIMIT, $limit));
    }

    public function hasSilverAccess(?UserPublic $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            $state = $this->levels->evaluate($user)['state'];
            $slug = (string) $state->level_slug;
        } catch (\Throwable $e) {
            return false;
        }

        return $this->levels->rank($slug) >= $this->levels->rank('silver');
    }

    /**
     * @return array{date:string, display_limit:int, has_silver_access:bool, deals:array<int, array<string, mixed>>}
     */
    public function dealsFor(?UserPublic $user = null, ?Carbon $date = null): array
    {
        $today = $date ? $date->copy() : now();
        $dateString = $today->toDateString();
        $hasSilver = $this->hasSilverAccess($user);
        $limit = $this->displayLimit();

        $allowedAudiences = $hasSilver
            ? [DailyDeal::AUDIENCE_UMUM, DailyDeal::AUDIENCE_SILVER]
            : [DailyDeal::AUDIENCE_UMUM];

        $pool = DailyDeal::query()
            ->with('merchant:id,title')
            ->where('aktif', true)
            ->whereIn('audience', $allowedAudiences)
            ->whereDate('start_date', '<=', $dateString)
            ->whereDate('end_date', '>=', $dateString)
            ->get();

        // Deterministik per hari: seed tanggal + jenis akses. Dengan begitu
        // pilihan tidak berubah saat refresh di hari yang sama.
        $seed = $dateString . '|' . ($hasSilver ? 'silver_plus' : 'umum');
        $sorted = $pool->sort(function (DailyDeal $a, DailyDeal $b) use ($seed) {
            $hashA = hash('crc32b', $seed . ':' . $a->id);
            $hashB = hash('crc32b', $seed . ':' . $b->id);

            return $hashA === $hashB ? ($a->id <=> $b->id) : strcmp($hashA, $hashB);
        })->values();

        $deals = $sorted->take($limit)->map(function (DailyDeal $deal) {
            return $this->present($deal);
        })->values()->all();

        return [
            'date' => $dateString,
            'display_limit' => $limit,
            'has_silver_access' => $hasSilver,
            'deals' => $deals,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DailyDeal $deal): array
    {
        return [
            'id' => (int) $deal->id,
            'title' => (string) $deal->title,
            'description' => $deal->description,
            'discount_text' => $deal->discount_text,
            'terms' => $deal->terms,
            'image_url' => $deal->image ? asset($deal->image) : null,
            'audience' => $deal->audience,
            'merchant' => $deal->merchant ? [
                'id' => (int) $deal->merchant->id,
                'title' => (string) $deal->merchant->title,
            ] : null,
            'period' => [
                'start_date' => optional($deal->start_date)->toDateString(),
                'end_date' => optional($deal->end_date)->toDateString(),
            ],
        ];
    }
}
