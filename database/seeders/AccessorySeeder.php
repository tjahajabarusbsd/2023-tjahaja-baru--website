<?php

namespace Database\Seeders;

use App\Models\Accessory;
use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Data dummy aksesoris untuk pengembangan PWA.
 * Jalankan: php artisan db:seed --class=AccessorySeeder
 *
 * Aman dijalankan berulang: item dicocokkan berdasarkan nama.
 */
class AccessorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::whereIn('name', ['Maxi', 'Matic', 'Sport', 'Moped', 'Classy'])
            ->pluck('id', 'name');

        $items = [
            ['Maxi', 'Windshield Smoke Touring', 285000, 12, 'Windshield akrilik 3 mm dengan lapisan anti gores. Meredam angin di kecepatan tinggi dan tetap jernih saat hujan.'],
            ['Maxi', 'Cover Body Waterproof', 165000, 25, 'Sarung bodi berbahan polyester berlapis, tahan air dan debu. Dilengkapi tali elastis dan lubang kunci.'],
            ['Maxi', 'Filter Udara Performance', 145000, 18, 'Filter udara busa dua lapis untuk aliran udara lebih lancar. Cocok untuk pemakaian harian tanpa ubah ECU.'],

            ['Matic', 'Helm Half Face Retro', 325000, 30, 'Helm half face dengan kaca bening anti UV, busa dalam bisa dilepas dan dicuci. Sudah ber-SNI.'],
            ['Matic', 'Jas Hujan Setelan', 135000, 40, 'Jas hujan setelan atas-bawah berbahan PVC tebal, jahitan las anti rembes. Tersedia ukuran L sampai XXL.'],
            ['Matic', 'Karpet Bordes Custom', 89000, 22, 'Karpet bordes potongan presisi untuk alas kaki, mudah dibersihkan dan tidak licin saat hujan.'],

            ['Sport', 'Knalpot Racing Slip-On', 1450000, 6, 'Knalpot aftermarket stainless dengan baffle bisa dilepas. Suara lebih padat, tetap lolos uji emisi harian.'],
            ['Sport', 'Spion CNC Universal', 185000, 15, 'Spion aluminium CNC dengan kaca lebar dan dudukan ulir 8/10 mm. Tersedia warna hitam, silver, dan titanium.'],
            ['Sport', 'Tank Pad Carbon', 95000, 20, 'Pelindung tangki motif carbon, mencegah baret dari resleting jaket dan sabuk. Perekat 3M tahan panas.'],

            ['Moped', 'Rantai + Gir Set', 275000, 14, 'Satu set rantai dan gir depan-belakang untuk penggantian berkala. Termasuk master link dan seal.'],
            ['Moped', 'Busi Iridium', 65000, 50, 'Busi iridium dengan percikan api lebih stabil, idling lebih halus, dan usia pakai lebih panjang.'],
            ['Moped', 'Oli Mesin Full Synthetic 0,8 L', 78000, 60, 'Oli mesin full synthetic SAE 10W-40 untuk mesin 4 tak. Menjaga suhu mesin stabil saat perjalanan jauh.'],

            ['Classy', 'Keranjang Retro', 210000, 8, 'Keranjang depan bergaya retro dengan rangka besi dan anyaman metal. Dilengkapi bracket pemasangan.'],
            ['Classy', 'Sarung Jok Kulit', 175000, 16, 'Sarung jok berbahan kulit sintetis dengan jahitan rapi, tahan panas dan mudah dipasang tanpa jok dilepas.'],
            ['Classy', 'Tas Jok Depan', 120000, 10, 'Tas kecil untuk menyimpan STNK dan dompet, dipasang di dalam kompartemen depan tanpa merusak panel.'],
            ['Classy', 'Windshield Tinggi Classic', 310000, 0, 'Windshield tinggi bergaya classic untuk pemakaian touring. Stok sedang kosong, hubungi dealer untuk ketersediaan.'],
        ];

        foreach ($items as [$categoryName, $name, $price, $stock, $description]) {
            Accessory::updateOrCreate(
                ['name' => $name],
                [
                    'category_id' => $categories[$categoryName] ?? null,
                    'price' => $price,
                    'stock' => $stock,
                    'description' => $description,
                    'image' => null,
                    'is_active' => true,
                ]
            );
        }
    }
}
