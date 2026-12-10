<?php

namespace App\Services;

use App\Models\MokasAd;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Reward iklan motor bekas: 1.000 Point sekali per iklan, hanya kalau
 * statusnya sukses DAN penjual meminta taksiran harga / tukar tambah dealer.
 */
class MokasAdPointService
{
    public const POINTS = 1000;
    public const RULE_KEY = 'mokas_ad_verified';

    public function __construct(private PointService $points) {}

    public function awardIfEligible(MokasAd $ad): bool
    {
        if ($ad->status !== 'sukses' || !$ad->minta_taksiran || $ad->poin_diberikan) {
            return false;
        }

        $user = $ad->user;

        if (!$user) {
            Log::warning('Iklan mokas sukses tapi user tidak ditemukan', ['ad_id' => $ad->id]);

            return false;
        }

        try {
            $result = $this->points->award($user, self::POINTS, self::RULE_KEY, [
                'source' => $ad,
                // Kunci tetap: perubahan status bolak-balik tidak menggandakan poin.
                'idempotency_key' => 'mokas_ad:' . $ad->id,
                // Reward verifikasi tidak dibatasi cap harian aktivitas.
                'count_toward_cap' => false,
                'title' => 'Iklan motor bekas terverifikasi',
                'note' => 'Reward taksiran harga & penukaran tukar tambah dealer.',
                'activity_type' => 'Iklan',
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal memberi Point untuk iklan motor bekas', [
                'ad_id' => $ad->id,
                'message' => $e->getMessage(),
            ]);

            return false;
        }

        $ad->forceFill([
            'poin_diberikan' => true,
            'poin_diberikan_at' => now(),
        ])->saveQuietly();

        Notification::create([
            'user_public_id' => $ad->user_public_id,
            'source_type' => MokasAd::class,
            'source_id' => $ad->id,
            'category' => 'Iklan',
            'title' => 'Iklan motor bekas disetujui',
            'description' => '+1.000 Point masuk: unit ' . $ad->merek_tipe . ' sudah diperiksa dealer.',
            'is_read' => false,
        ]);

        return $result['awarded'] > 0;
    }
}
