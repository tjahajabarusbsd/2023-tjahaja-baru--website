<?php

namespace Database\Seeders;

use App\Models\CulinaryMenuItem;
use App\Models\CulinaryPlace;
use Illuminate\Database\Seeder;

/**
 * Data contoh modul Kuliner untuk pengembangan lokal.
 *
 * Isi dan angka mengikuti prototipe `261129-ThetaApp-Draft.html`
 * (7 tempat, menu, harga, aspek penilaian, jumlah ulasan).
 * Nilai `rating_*`, `review_count`, dan `menu` sengaja diisi sebagai
 * cache awal; saat ulasan nyata disetujui, service moderasi akan
 * menghitung ulang dari data ulasan.
 *
 * Jalankan hanya bila perlu:
 *   php artisan db:seed --class=CulinaryDemoSeeder
 */
class CulinaryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $places = [
            [
                'name' => 'Kinol',
                'type' => 'kafe',
                'merchant_id' => 1, // Kinol Bistro (unit grup)
                'address' => 'Jl. Veteran, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9420127,
                'longitude' => 100.4222880,
                'ratings' => [4.8, 4.5, 4.2],
                'reviews' => 162,
                'menus' => [
                    ['Kopi susu gula aren', 25000, 4.6, 140],
                    ['Americano', 22000, 4.4, 58],
                    ['Croissant butter', 28000, 4.5, 41],
                ],
            ],
            [
                'name' => 'RM Padang Contoh',
                'type' => 'resto_padang',
                'address' => 'Jl. Pasar Raya, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9369590,
                'longitude' => 100.4208915,
                'ratings' => [3.9, 4.4, 4.6],
                'reviews' => 238,
                'menus' => [
                    ['Rendang', 22000, 4.8, 210],
                    ['Gulai tunjang', 25000, 4.6, 73],
                    ['Dendeng batokok', 24000, 4.5, 66],
                    ['Ayam pop', 20000, 4.4, 51],
                ],
            ],
            [
                'name' => 'Hawker Bistro',
                'type' => 'oriental',
                'merchant_id' => 2, // Hawker Bistro (unit grup)
                'address' => 'Jl. Khatib Sulaiman, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9503794,
                'longitude' => 100.4358014,
                'ratings' => [4.6, 4.4, 4.3],
                'reviews' => 84,
                'menus' => [
                    ['Nasi goreng hawker', 38000, 4.5, 52],
                    ['Kwetiau goreng', 36000, 4.4, 33],
                    ['Dimsum', 30000, 4.3, 27],
                ],
            ],
            [
                'name' => 'Resto Sunda Contoh',
                'type' => 'resto_sunda',
                'address' => 'Jl. Sawahan, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9690722,
                'longitude' => 100.4092016,
                'ratings' => [4.4, 4.3, 4.2],
                'reviews' => 57,
                'menus' => [
                    ['Nasi timbel', 35000, 4.6, 44],
                    ['Ayam goreng serundeng', 32000, 4.4, 29],
                    ['Karedok', 18000, 4.2, 12],
                ],
            ],
            [
                'name' => 'Toko Roti Contoh',
                'type' => 'bakery',
                'address' => 'Jl. H. Agus Salim, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9403551,
                'longitude' => 100.4055159,
                'ratings' => [4.2, 4.3, 4.4],
                'reviews' => 45,
                'menus' => [
                    ['Roti srikaya', 12000, 4.4, 38],
                    ['Bolu pandan', 45000, 4.3, 19],
                    ['Donat', 8000, 4.1, 22],
                ],
            ],
            [
                'name' => 'Warkop Contoh',
                'type' => 'warkop',
                'address' => 'Jl. Purus, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9486379,
                'longitude' => 100.4129740,
                'ratings' => [3.6, 4.4, 4.8],
                'reviews' => 110,
                'menus' => [
                    ['Kopi talua', 15000, 4.7, 96],
                    ['Teh talua', 15000, 4.5, 40],
                    ['Lontong sayur', 13000, 4.4, 35],
                ],
            ],
            [
                'name' => 'Kedai Bakso Contoh',
                'type' => 'bakso_mie',
                'address' => 'Jl. Pondok, Padang',
                'kota' => 'Padang',
                'latitude' => -0.9310434,
                'longitude' => 100.4113551,
                'ratings' => [3.8, 4.2, 4.5],
                'reviews' => 70,
                'menus' => [
                    ['Bakso urat', 25000, 4.5, 61],
                    ['Mie ayam', 18000, 4.3, 30],
                ],
            ],
        ];

        foreach ($places as $data) {
            $ratings = $data['ratings'];

            $place = CulinaryPlace::updateOrCreate(
                ['name' => $data['name']],
                [
                    'merchant_id' => $data['merchant_id'] ?? null,
                    'type' => $data['type'],
                    'address' => $data['address'],
                    'kota' => $data['kota'],
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                    'maps_url' => CulinaryPlace::mapsUrlFor($data['latitude'], $data['longitude']),
                    'is_active' => true,
                    'is_verified' => true,
                    'source' => 'admin',
                    'rating_design' => $ratings[0],
                    'rating_service' => $ratings[1],
                    'rating_price' => $ratings[2],
                    'rating_avg' => round(array_sum($ratings) / 3, 2),
                    'review_count' => $data['reviews'],
                    'menu_count' => count($data['menus']),
                ]
            );

            foreach ($data['menus'] as [$name, $price, $rating, $reviews]) {
                CulinaryMenuItem::updateOrCreate(
                    [
                        'place_id' => $place->id,
                        'name_key' => CulinaryMenuItem::normalizeName($name),
                    ],
                    [
                        'name' => $name,
                        'price' => $price,
                        'price_verified_at' => now(),
                        'rating_avg' => $rating,
                        'review_count' => $reviews,
                        'is_active' => true,
                        'is_verified' => true,
                    ]
                );
            }
        }
    }
}
