<?php

namespace Database\Seeders;

use App\Models\DailyDeal;
use App\Models\DailyDealSetting;
use App\Models\Merchant;
use Illuminate\Database\Seeder;

/**
 * Konten awal deal harian. Semua dibuat NONAKTIF agar admin bisa meninjau
 * dan mengaktifkan setelah kesepakatan dengan merchant.
 */
class DailyDealSeeder extends Seeder
{
    public function run(): void
    {
        DailyDealSetting::query()->firstOrCreate([], ['display_limit' => 3]);

        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();

        $merchantId = function (array $patterns): ?int {
            return Merchant::query()
                ->where(function ($query) use ($patterns) {
                    foreach ($patterns as $pattern) {
                        $query->orWhere('title', 'like', '%' . $pattern . '%');
                    }
                })
                ->value('id');
        };

        $deals = [
            [
                'title' => 'Kopi susu gula aren',
                'description' => 'Kopi susu gula aren Kinol dengan harga spesial.',
                'discount_text' => 'Harga spesial',
                'terms' => 'Berlaku di Kinol Bistro selama periode deal. Tidak dapat digabung dengan promo lain.',
                'merchant_id' => $merchantId(['Kinol']),
                'audience' => DailyDeal::AUDIENCE_UMUM,
                'sort_order' => 1,
            ],
            [
                'title' => 'Diskon 10% kebutuhan dapur',
                'description' => 'Potongan 10% untuk belanja kebutuhan dapur pilihan di Theta Mart.',
                'discount_text' => 'Diskon 10%',
                'terms' => 'Berlaku untuk produk tertentu di Theta Mart selama periode deal.',
                'merchant_id' => $merchantId(['Theta Mart']),
                'audience' => DailyDeal::AUDIENCE_UMUM,
                'sort_order' => 2,
            ],
            [
                'title' => 'Es teh + kentang',
                'description' => 'Paket hemat es teh dan kentang goreng di Hawker Bistro.',
                'discount_text' => 'Paket hemat',
                'terms' => 'Berlaku di Hawker Bistro selama periode deal, selama persediaan masih ada.',
                'merchant_id' => $merchantId(['Hawker']),
                'audience' => DailyDeal::AUDIENCE_UMUM,
                'sort_order' => 3,
            ],
            [
                'title' => 'Gratis es teh untuk Silver ke atas',
                'description' => 'Benefit khusus pengguna level Silver ke atas.',
                'discount_text' => 'Gratis es teh',
                'terms' => 'Berlaku untuk pengguna level Silver, Gold, dan Platinum di Hawker Bistro.',
                'merchant_id' => $merchantId(['Hawker']),
                'audience' => DailyDeal::AUDIENCE_SILVER,
                'sort_order' => 4,
            ],
        ];

        foreach ($deals as $deal) {
            DailyDeal::query()->firstOrCreate(
                ['title' => $deal['title'], 'audience' => $deal['audience']],
                array_merge($deal, [
                    'start_date' => $start,
                    'end_date' => $end,
                    'aktif' => false,
                ])
            );
        }
    }
}
