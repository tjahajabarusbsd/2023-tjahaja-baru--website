<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MokasController extends Controller
{
    /**
     * Hanya kolom ini yang boleh keluar ke publik.
     * Kolom baru di upstream tidak otomatis ikut terbuka.
     */
    private const KOLOM_PUBLIK = [
        'a_nomor',
        'd_nama',
        'b_prod_nm',
        'a_tahun',
        'a_status',
        'a_tgl_masuk',
        'c_ket',
        'umur_unit',
    ];

    private const CACHE_KEY = 'mokas_list';
    private const CACHE_TTL = 300; // detik
    private const LOCK_KEY = 'mokas_list_fetch';
    private const MAKS_BARIS = 100;

    private function _fetchMokasMentah(): ?array
    {
        $url = config('services.mokas_list.url');
        $secret = config('services.mokas_list.secret');

        if (empty($url) || empty($secret)) {
            Log::warning('Konfigurasi API mokas belum lengkap.');
            return null;
        }

        $token = md5(now('Asia/Jakarta')->format('Y_m_d') . $secret);

        try {
            $response = Http::connectTimeout(3)
                ->timeout(5)
                ->withHeaders(['X-XSRF-TOKEN' => $token])
                ->get($url);
        } catch (ConnectionException $e) {
            Log::warning('Gagal konek ke API mokas', ['message' => $e->getMessage()]);
            return null;
        }

        if (!$response->successful()) {
            Log::warning('API mokas membalas status gagal', ['status' => $response->status()]);
            return null;
        }

        $data = $response->json();

        if (!is_array($data) || !isset($data['rows']) || !is_array($data['rows'])) {
            Log::warning('Bentuk response API mokas tidak sesuai ekspektasi', [
                'keys' => is_array($data) ? array_keys($data) : gettype($data),
            ]);
            return null;
        }

        return $data;
    }

    private function _normalizeTotal($total, int $fallback): int
    {
        if (is_array($total)) {
            foreach ($total as $value) {
                if (is_numeric($value)) {
                    return (int) $value;
                }
            }
            return $fallback;
        }

        return is_numeric($total) ? (int) $total : $fallback;
    }

    /**
     * Susun payload publik: saring kolom, ubah ke field ramah, batasi jumlah
     * baris. Hasil inilah yang disimpan ke cache -- data mentah (nomor
     * rangka/mesin/plat/BPKB) tidak pernah ikut tersimpan.
     */
    private function _buildPublicPayload(array $data): array
    {
        // Satu baris rusak dari upstream tidak boleh menjatuhkan seluruh daftar.
        $rows = array_values(array_filter($data['rows'], 'is_array'));

        $rows = array_map(function (array $row) {
            $row = array_intersect_key($row, array_flip(self::KOLOM_PUBLIK));

            return $this->_formatMokas($row);
        }, $rows);

        return [
            'rows' => array_slice($rows, 0, self::MAKS_BARIS),
            'total' => $this->_normalizeTotal($data['total'] ?? null, count($rows)),
        ];
    }

    /**
     * Payload publik dari cache, atau ambil dari sumber kalau belum ada.
     * Memakai lock supaya saat cache kedaluwarsa hanya satu request yang
     * memanggil API penjualan (menghindari thundering herd).
     */
    private function _payloadPublik(): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $lock = Cache::lock(self::LOCK_KEY, 15);

        try {
            // Cukup 5 detik: fetch normal ke API penjualan < 1 detik, jadi kalau
            // lock masih ditahan selama ini berarti memang sedang bermasalah.
            $lock->block(5);
        } catch (LockTimeoutException $e) {
            // Request lain masih mengambil data; pakai cache lama kalau ada.
            $cached = Cache::get(self::CACHE_KEY);

            return is_array($cached) ? $cached : null;
        }

        try {
            // Bisa jadi request lain sudah mengisi cache saat kita menunggu lock.
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $cached;
            }

            $data = $this->_fetchMokasMentah();

            if ($data === null) {
                return null;
            }

            $payload = $this->_buildPublicPayload($data);
            Cache::put(self::CACHE_KEY, $payload, self::CACHE_TTL);

            return $payload;
        } finally {
            $lock->release();
        }
    }

    /**
     * Ubah satu baris mentah (sudah disaring ke kolom publik) jadi field yang
     * ramah dibaca klien.
     */
    private function _formatMokas(array $row): array
    {
        $merek = $this->_teks($row['d_nama'] ?? null);
        $model = $this->_teks($row['b_prod_nm'] ?? null);

        return [
            'id' => $this->_toInt($row['a_nomor'] ?? null),
            'nama' => trim(implode(' ', array_filter([$merek, $model]))),
            'merek' => $merek,
            'model' => $model,
            'warna' => $this->_teks($row['c_ket'] ?? null),
            'tahun' => $this->_toInt($row['a_tahun'] ?? null),
            'status' => $this->_teks($row['a_status'] ?? null),
            'tanggal_masuk' => $this->_formatTanggal($row['a_tgl_masuk'] ?? null),
            'umur_unit' => $this->_toInt($row['umur_unit'] ?? null),
        ];
    }

    private function _teks($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function _toInt($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Tanggal dari API penjualan -> format Indonesia, null kalau kosong atau
     * tidak bisa di-parse (satu tanggal rusak tidak menjatuhkan daftar).
     */
    private function _formatTanggal($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->translatedFormat('d F Y');
        } catch (\Throwable $e) {
            Log::warning('Gagal parse tanggal dari API mokas', [
                'tanggal' => $value,
                'message' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * GET /api/v1/mokas
     */
    public function index(): JsonResponse
    {
        $payload = $this->_payloadPublik();

        if ($payload === null) {
            return ApiResponse::error(
                'Tidak dapat mengambil data motor bekas saat ini. Silakan coba lagi.',
                503
            );
        }

        return ApiResponse::success('Daftar motor bekas berhasil diambil', [
            'rows' => $payload['rows'],
            'total' => $payload['total'],
        ]);
    }
}
