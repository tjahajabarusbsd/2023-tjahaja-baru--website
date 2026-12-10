<?php

namespace App\Console\Commands;

use App\Services\MokasService;
use Illuminate\Console\Command;

class MokasSync extends Command
{
    protected $signature = 'mokas:sync
        {--check : Hanya tampilkan status konfigurasi, tanpa menarik data}';

    protected $description = 'Tarik daftar unit motor bekas dari API penjualan ke tabel mokas_listings (untuk diisi harganya)';

    public function handle(MokasService $service): int
    {
        if ($this->option('check')) {
            return $this->tampilkanStatusKonfigurasi();
        }

        $hasil = $service->sinkronkan();

        if ($hasil['gagal']) {
            $this->error('Gagal mengambil data dari API motor bekas.');
            $this->newLine();
            $this->line('Periksa hal berikut:');
            $this->line('  1. .env: GET_URL_MOKAS_LIST dan RIWAYAT_SERVICE_SECRET terisi (tanpa spasi di sekitar "=").');
            $this->line('  2. Kalau .env baru diubah padahal pernah config:cache, jalankan: php artisan config:clear');
            $this->line('  3. Detail error ada di storage/logs/laravel.log (cari "mokas").');
            $this->line('  4. Cek cepat tanpa menarik data: php artisan mokas:sync --check');

            return self::FAILURE;
        }

        $this->info("Selesai: {$hasil['baru']} unit baru, {$hasil['diperbarui']} unit diperbarui.");

        return self::SUCCESS;
    }

    private function tampilkanStatusKonfigurasi(): int
    {
        $url = (string) config('services.mokas_list.url');
        $secret = (string) config('services.mokas_list.secret');

        $this->line('URL (GET_URL_MOKAS_LIST): ' . ($url !== ''
            ? 'terisi, skema ' . (parse_url($url, PHP_URL_SCHEME) ?: '-') . ', panjang ' . strlen($url) . ' karakter'
            : 'KOSONG'));
        $this->line('Secret (RIWAYAT_SERVICE_SECRET): ' . ($secret !== '' ? 'terisi' : 'KOSONG'));
        $this->line('Config cache: ' . (app()->configurationIsCached()
            ? 'AKTIF — setelah mengubah .env wajib jalankan php artisan config:clear'
            : 'tidak aktif'));

        return self::SUCCESS;
    }
}
