<?php

namespace Database\Seeders;

use App\Models\Apparel;
use App\Models\ApparelCategory;
use Illuminate\Database\Seeder;

/**
 * Data dummy apparel untuk pengembangan PWA.
 * Jalankan: php artisan db:seed --class=ApparelSeeder
 *
 * Aman dijalankan berulang: kategori dan item dicocokkan berdasarkan nama.
 */
class ApparelSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Pakaian' => 1,
            'Pelindung' => 2,
            'Jas Hujan' => 3,
            'Lainnya' => 4,
        ];

        $categoryIds = [];

        foreach ($categories as $name => $sortOrder) {
            $category = ApparelCategory::updateOrCreate(
                ['name' => $name],
                ['sort_order' => $sortOrder, 'is_active' => true]
            );

            $categoryIds[$name] = $category->id;
        }

        $items = [
            ['Pakaian', 'Jaket Touring THETA', 385000, 18, 'Jaket touring berbahan taslan dengan lapisan tahan angin, empat kantong, dan reflektor di punggung. Tersedia ukuran M–XXL.'],
            ['Pakaian', 'Kaos Polo THETA', 135000, 40, 'Kaos polo cotton combed 24s dengan bordir logo THETA. Nyaman untuk harian maupun kegiatan komunitas.'],
            ['Pakaian', 'Jersey Riding Lengan Panjang', 215000, 24, 'Jersey lengan panjang bahan dry-fit, cepat kering dan tidak gerah. Cocok untuk perjalanan jauh.'],
            ['Pakaian', 'Celana Cargo Riding', 265000, 16, 'Celana cargo dengan panel ripstop di lutut dan pinggul, dilengkapi tali penyesuai di kaki.'],

            ['Pelindung', 'Rompi Protektor', 425000, 10, 'Rompi dengan pelindung punggung, dada, dan bahu ber-SNI. Rangka mesh agar sirkulasi udara tetap lancar.'],
            ['Pelindung', 'Sarung Tangan Full Finger', 175000, 32, 'Sarung tangan kulit sintetis dengan pelindung knuckle dan ujung jari sentuh layar.'],
            ['Pelindung', 'Pelindung Lutut Universal', 145000, 20, 'Pelindung lutut dengan strap elastis dan busa tebal, ringan dipakai di dalam maupun luar celana.'],
            ['Pelindung', 'Masker Riding Anti Polusi', 55000, 45, 'Masker berbahan neoprene dengan filter karbon aktif, dapat dicuci dan dipakai ulang.'],

            ['Jas Hujan', 'Jas Hujan Setelan Premium', 195000, 28, 'Setelan atasan dan bawahan berbahan PVC berlapis, jahitan las anti rembes, dilengkapi tas penyimpanan.'],
            ['Jas Hujan', 'Jas Hujan Ponco', 125000, 35, 'Jas hujan ponco menutupi tubuh dan tas, ada tali pengikat pinggang agar tidak berkibar saat berkendara.'],
            ['Jas Hujan', 'Cover Sepatu Hujan', 75000, 30, 'Pelindung sepatu berbahan anti air dengan sol karet anti slip, dipakai di luar sepatu biasa.'],

            ['Lainnya', 'Topi Baseball THETA', 95000, 25, 'Topi baseball dengan bordir logo THETA dan tali penyesuai di belakang.'],
            ['Lainnya', 'Tas Pinggang Riding', 155000, 14, 'Tas pinggang tahan air dengan dua kompartemen, cocok untuk dompet, ponsel, dan dokumen motor.'],
            ['Lainnya', 'Neck Gaiter / Buff', 65000, 38, 'Kain buff multifungsi berbahan microfiber, bisa dipakai sebagai penutup leher, kepala, atau wajah.'],
            ['Lainnya', 'Kaus Kaki Riding', 45000, 50, 'Kaus kaki tebal dengan bantalan di tumit dan ujung kaki, mengurangi pegal saat perjalanan panjang.'],
            ['Lainnya', 'Gantungan Kunci Motif Motor', 25000, 0, 'Gantungan kunci akrilik motif motor Yamaha. Stok kosong sementara, hubungi dealer untuk ketersediaan.'],
        ];

        foreach ($items as [$categoryName, $name, $price, $stock, $description]) {
            Apparel::updateOrCreate(
                ['name' => $name],
                [
                    'apparel_category_id' => $categoryIds[$categoryName] ?? null,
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
