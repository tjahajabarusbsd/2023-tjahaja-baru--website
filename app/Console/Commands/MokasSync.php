<?php

namespace App\Console\Commands;

use App\Services\MokasService;
use Illuminate\Console\Command;

class MokasSync extends Command
{
    protected $signature = 'mokas:sync';

    protected $description = 'Tarik daftar unit motor bekas dari API penjualan ke tabel mokas_listings (untuk diisi harganya)';

    public function handle(MokasService $service): int
    {
        $hasil = $service->sinkronkan();

        if ($hasil['gagal']) {
            $this->error('Gagal mengambil data dari API motor bekas. Cek koneksi/konfigurasi (GET_URL_MOKAS_LIST).');
            return self::FAILURE;
        }

        $this->info("Selesai: {$hasil['baru']} unit baru, {$hasil['diperbarui']} unit diperbarui.");

        return self::SUCCESS;
    }
}
