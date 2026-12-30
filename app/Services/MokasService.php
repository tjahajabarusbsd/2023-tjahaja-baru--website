<?php

namespace App\Services;

use App\Models\MokasListing;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sumber data motor bekas (mokas).
 *
 * Data unit diambil dari API database penjualan (tanpa harga); harga jual,
 * DP, kondisi, dan deskripsi disimpan di tabel mokas_listings dan digabung
 * saat payload disusun.
 */
class MokasService
{
    /**
     * Hanya kolom ini yang boleh keluar ke publik. Nomor rangka/mesin/plat/BPKB
     * sengaja tidak termasuk supaya identitas kendaraan tidak terekspos.
     */
    public const KOLOM_UPSTREAM = [
        'a_nomor',
        'd_nama',
        'b_prod_nm',
        'a_tahun',
        'a_status',
        'a_tgl_masuk',
        'c_ket',
        'umur_unit',
    ];

    public const CACHE_KEY = 'mokas_list';
    private const CACHE_TTL = 300;
    private const LOCK_KEY = 'mokas_list_fetch';
    private const MAKS_BARIS = 100;

    /**
     * Ambil data mentah dari API penjualan. Return null kalau gagal dengan
     * cara APAPUN -- caller menganggapnya "tidak tersedia saat ini".
     */
    public function fetchMentah(): ?array
    {
        $url = config('services.mokas_list.url');
        $secret = config('services.mokas_list.secret');

        if (empty($url) || empty($secret)) {
            Log::warning('Konfigurasi API mokas belum lengkap.', [
                'url_terisi' => !empty($url),
                'secret_terisi' => !empty($secret),
                'config_tercache' => app()->configurationIsCached(),
            ]);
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

    /**
     * Payload publik (unit + harga) dari cache, atau ambil dari sumber.
     * Lock dipakai supaya saat cache kedaluwarsa hanya satu request yang
     * memanggil API penjualan.
     */
    public function payloadPublik(): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $lock = Cache::lock(self::LOCK_KEY, 15);

        try {
            // Fetch normal < 1 detik; kalau lock masih ditahan selama ini,
            // berarti sumbernya sedang bermasalah.
            $lock->block(5);
        } catch (LockTimeoutException $e) {
            $cached = Cache::get(self::CACHE_KEY);

            return is_array($cached) ? $cached : null;
        }

        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $cached;
            }

            $data = $this->fetchMentah();

            if ($data === null) {
                return null;
            }

            $payload = $this->buildPayload($data);
            Cache::put(self::CACHE_KEY, $payload, self::CACHE_TTL);

            return $payload;
        } finally {
            $lock->release();
        }
    }

    /**
     * Satu unit berdasarkan a_nomor.
     */
    public function unit(int $id): ?array
    {
        $payload = $this->payloadPublik();

        if ($payload === null) {
            return null;
        }

        foreach ($payload['rows'] as $row) {
            if (($row['id'] ?? null) === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Daftar unit dengan filter merek & tahun minimum, plus facet untuk UI
     * (brand + jumlah unit, rentang tahun). Facet dihitung dari seluruh unit,
     * bukan hasil filter, supaya chip brand tidak saling menghilangkan.
     */
    public function daftar(?string $merek = null, ?int $tahunMin = null): ?array
    {
        $payload = $this->payloadPublik();

        if ($payload === null) {
            return null;
        }

        $rows = $payload['rows'];

        $brands = [];
        $tahunList = [];

        foreach ($rows as $row) {
            $brand = $row['merek'] ?? null;

            if ($brand) {
                $brands[$brand] = ($brands[$brand] ?? 0) + 1;
            }

            if (is_int($row['tahun'] ?? null)) {
                $tahunList[] = $row['tahun'];
            }
        }

        $facetBrand = [];
        foreach ($brands as $namaBrand => $totalBrand) {
            $facetBrand[] = ['nama' => $namaBrand, 'total' => $totalBrand];
        }
        usort($facetBrand, fn ($a, $b) => strcmp($a['nama'], $b['nama']));

        $filtered = array_values(array_filter($rows, function (array $row) use ($merek, $tahunMin) {
            if ($merek !== null && $merek !== '' && strcasecmp((string) ($row['merek'] ?? ''), $merek) !== 0) {
                return false;
            }

            if ($tahunMin !== null && (int) ($row['tahun'] ?? 0) < $tahunMin) {
                return false;
            }

            return true;
        }));

        return [
            'rows' => array_slice($filtered, 0, self::MAKS_BARIS),
            'total' => count($filtered),
            'brands' => $facetBrand,
            'tahun' => [
                'min' => $tahunList ? min($tahunList) : null,
                'maks' => $tahunList ? max($tahunList) : null,
            ],
            'filter' => [
                'merek' => $merek !== null && $merek !== '' ? $merek : null,
                'tahun_min' => $tahunMin,
            ],
        ];
    }

    /**
     * Susun payload publik: saring kolom upstream, gabung harga lokal, ubah ke
     * field ramah, batasi jumlah baris. Hasil inilah yang disimpan ke cache --
     * data mentah (nomor rangka/mesin/plat/BPKB) tidak pernah ikut tersimpan.
     */
    public function buildPayload(array $data): array
    {
        // Satu baris rusak dari upstream tidak boleh menjatuhkan seluruh daftar.
        $rows = array_values(array_filter($data['rows'], 'is_array'));

        $ids = [];
        foreach ($rows as $row) {
            $id = $this->_toInt($row['a_nomor'] ?? null);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        $listings = MokasListing::whereIn('external_id', $ids)
            ->get()
            ->keyBy('external_id');

        $hasil = [];

        foreach ($rows as $row) {
            $row = array_intersect_key($row, array_flip(self::KOLOM_UPSTREAM));
            $id = $this->_toInt($row['a_nomor'] ?? null);
            $listing = $id !== null ? $listings->get($id) : null;

            // Unit yang disembunyikan admin atau sudah tidak ada di sumber
            // (terjual/ditarik) tidak ikut tampil.
            if ($listing && (!$listing->is_published || !$listing->tersedia)) {
                continue;
            }

            $hasil[] = $this->_formatMokas($row, $listing);
        }

        return [
            'rows' => array_slice($hasil, 0, self::MAKS_BARIS),
            'total' => $this->_normalizeTotal($data['total'] ?? null, count($hasil)),
        ];
    }

    /**
     * Sinkronkan daftar unit dari API penjualan ke tabel mokas_listings supaya
     * admin punya baris untuk diisi harga. Harga/kondisi yang sudah ada tidak
     * diubah; hanya snapshot nama & tahun yang diperbarui.
     *
     * @return array{baru:int, diperbarui:int, gagal:bool}
     */
    public function sinkronkan(): array
    {
        $data = $this->fetchMentah();

        if ($data === null) {
            return ['baru' => 0, 'diperbarui' => 0, 'gagal' => true];
        }

        $baru = 0;
        $diperbarui = 0;
        $ids = [];

        foreach (array_filter($data['rows'], 'is_array') as $row) {
            $id = $this->_toInt($row['a_nomor'] ?? null);

            if ($id === null) {
                continue;
            }

            $ids[] = $id;

            $listing = MokasListing::firstOrNew(['external_id' => $id]);

            if (!$listing->exists) {
                $baru++;
            } else {
                $diperbarui++;
            }

            // Merek dan model dipisah: brand = HONDA, nama = BEAT SPORTY CBS.
            $listing->brand = $this->_teks($row['d_nama'] ?? null);
            $listing->nama = $this->_teks($row['b_prod_nm'] ?? null);
            $listing->tahun = $this->_toInt($row['a_tahun'] ?? null);
            $listing->tersedia = true;

            // saveQuietly: hindari reset cache berkali-kali, cukup sekali di bawah.
            $listing->saveQuietly();
        }

        // Unit yang sudah tidak muncul di sumber (terjual/ditarik) ditandai
        // tidak tersedia, bukan dihapus, supaya harga & catatannya tetap ada.
        if (!empty($ids)) {
            MokasListing::whereNotIn('external_id', $ids)
                ->where('tersedia', true)
                ->update(['tersedia' => false]);
        }

        Cache::forget(self::CACHE_KEY);

        return ['baru' => $baru, 'diperbarui' => $diperbarui, 'gagal' => false];
    }

    private function _formatMokas(array $row, ?MokasListing $listing): array
    {
        $merek = $this->_teks($row['d_nama'] ?? null);
        $model = $this->_teks($row['b_prod_nm'] ?? null);
        $harga = $listing?->harga;

        return [
            'id' => $this->_toInt($row['a_nomor'] ?? null),
            'nama' => $model,
            'merek' => $merek,
            'model' => $model,
            'warna' => $this->_teks($row['c_ket'] ?? null),
            'tahun' => $this->_toInt($row['a_tahun'] ?? null),
            'status' => $this->_teks($row['a_status'] ?? null),
            'tanggal_masuk' => $this->_formatTanggal($row['a_tgl_masuk'] ?? null),
            'umur_unit' => $this->_toInt($row['umur_unit'] ?? null),

            // Data tambahan dari database sendiri.
            'km' => $listing?->km !== null ? (int) $listing->km : null,
            'gambar' => $listing?->gambar ? asset($listing->gambar) : null,

            // Harga hanya dari database sendiri; null berarti "hubungi dealer".
            'harga' => $harga !== null ? (int) $harga : null,
            'harga_tersedia' => $harga !== null && (int) $harga > 0,
            'harga_dp' => $listing?->harga_dp !== null ? (int) $listing->harga_dp : null,
            'kondisi' => $listing?->kondisi,
            'deskripsi' => $listing?->deskripsi,

            // Diisi ulang per request oleh tandaiMilikPermohonan() (tidak di-cache).
            'is_mine' => false,
        ];
    }

    /**
     * Tandai unit yang berasal dari permohonan jual milik user yang sedang
     * login. Hanya permohonan berstatus `sukses` yang sudah dipasangkan admin
     * ke unit di sistem penjualan (mokas_listing_id) yang dianggap milik user.
     * Payload cache tidak diubah; perubahan hanya pada salinan request ini.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function tandaiMilikPermohonan(array $payload, ?\App\Models\UserPublic $user): array
    {
        foreach ($payload['rows'] as &$row) {
            $row['is_mine'] = false;
        }
        unset($row);

        if (!$user) {
            return $payload;
        }

        $ownedExternalIds = \App\Models\MokasAd::query()
            ->where('user_public_id', $user->id)
            ->where('status', 'sukses')
            ->whereNotNull('mokas_listing_id')
            ->with('listing')
            ->get()
            ->map(fn ($ad) => $ad->listing?->external_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($ownedExternalIds)) {
            return $payload;
        }

        $lookup = array_flip($ownedExternalIds);

        foreach ($payload['rows'] as &$row) {
            $row['is_mine'] = isset($lookup[(int) ($row['id'] ?? 0)]);
        }
        unset($row);

        return $payload;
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
}
