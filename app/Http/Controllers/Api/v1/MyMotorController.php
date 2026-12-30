<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\MyMotorRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\NomorRangka;
use App\Models\MasterPart;
use App\Models\Notification;
use App\Services\Account\ProfileCompletionPointService;
use App\Services\Motor\MotorOwnershipService;
use App\Services\Notification\FcmService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class MyMotorController extends Controller
{
    public function register(MyMotorRequest $request)
    {
        $user = Auth::user();

        $nomorRangkaInput = strtoupper(preg_replace('/\s+/', '', (string) $request->nomor_rangka));

        if (!preg_match('/^[A-Z0-9]{5,20}$/', $nomorRangkaInput)) {
            return ApiResponse::error('Nomor rangka tidak valid.', 422);
        }

        $existingMotor = NomorRangka::where('nomor_rangka', $nomorRangkaInput)
            ->where('status_verifikasi', '!=', 'rejected')
            ->first();

        if ($existingMotor) {
            return ApiResponse::error('Motor dengan nomor rangka ini sudah terdaftar.', 409);
        }

        // Verifikasi otomatis: cocokkan nomor rangka + NIK ke data penjualan.
        // API gagal/timeout tidak menggagalkan pendaftaran — motor tetap
        // pending dan diverifikasi manual admin.
        $ownership = app(MotorOwnershipService::class)->check($nomorRangkaInput, (string) $request->nik);
        $isVerified = $ownership === MotorOwnershipService::OWNER;

        // Lengkapi nomor plat & nama model dari data servis (sumber yang sama
        // dengan verifikasi manual admin). Gagal fetch tidak membatalkan.
        $nomorPlat = null;
        $namaModel = null;
        if ($isVerified) {
            $dataMentah = $this->_fetchRiwayatServisMentah($nomorRangkaInput);
            if (is_array($dataMentah) && $dataMentah !== []) {
                $nomorPlat = $dataMentah[0]['plat'] ?? null;
                $namaModel = $dataMentah[0]['prod_nm'] ?? null;
            }
        }

        $nomorRangka = NomorRangka::create([
            'nomor_rangka' => $nomorRangkaInput,
            'phone_number' => $request->phone_number,
            'user_public_id' => $user->id,
            'nomor_plat' => $nomorPlat,
            'nama_model' => $namaModel,
            'status_verifikasi' => $isVerified ? 'verified' : 'pending',
        ]);

        if (!$nomorRangka) {
            return ApiResponse::error('Gagal mendaftarkan motor. Silakan coba lagi.', 500);
        }

        if ($isVerified) {
            Log::info('Motor terverifikasi otomatis untuk user_id=' . $user->id);

            app(FcmService::class)->sendToUser(
                $user,
                'Verifikasi Nomor Rangka Berhasil',
                'Nomor rangka Anda telah berhasil diverifikasi.'
            );

            Notification::create([
                'user_public_id' => $user->id,
                'source_type' => NomorRangka::class,
                'source_id' => $nomorRangka->id,
                'category' => 'Nomor Rangka',
                'title' => 'Verifikasi Nomor Rangka Berhasil',
                'description' => 'Nomor rangka Anda telah berhasil diverifikasi.',
                'is_read' => false,
            ]);
        }

        try {
            app(ProfileCompletionPointService::class)->awardIfEligible($user);
        } catch (\Throwable $e) {
            Log::warning('Gagal memberi Point lengkapi profil user_id=' . $user->id . ': ' . $e->getMessage());
        }

        return ApiResponse::success(
            $isVerified
                ? 'Motor berhasil didaftarkan dan terverifikasi otomatis'
                : 'Motor berhasil didaftarkan dan menunggu verifikasi admin',
            [
                'motor_id' => (string) $nomorRangka->id,
                'nomor_rangka' => $nomorRangkaInput,
                'status_verifikasi' => $nomorRangka->status_verifikasi,
            ]
        );
    }

    /**
     * Ambil data mentah riwayat servis dari API database penjualan untuk
     * satu nomor rangka.
     *
     * Return null kalau gagal dengan cara APAPUN (koneksi putus, timeout,
     * response bukan sukses, atau bentuk data tidak sesuai ekspektasi) --
     * caller WAJIB menganggap null sebagai "riwayat tidak tersedia saat
     * ini", bukan "riwayat kosong secara permanen".
     *
     * Disatukan di sini supaya list() dan getRiwayatServis() tidak
     * duplikasi logic membangun token & memanggil API eksternal yang
     * sama persis.
     */
    private const RIWAYAT_CACHE_TTL = 1800;
    private const RIWAYAT_CONNECT_TIMEOUT = 3;
    private const RIWAYAT_TIMEOUT = 5;

    private function _riwayatCacheKey(string $nomorRangka): string
    {
        return 'riwayat_servis:' . strtoupper(trim($nomorRangka));
    }

    private function _fetchRiwayatServisMentah(string $nomorRangka): ?array
    {
        $cacheKey = $this->_riwayatCacheKey($nomorRangka);
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $urlServices = config('services.riwayat_service.url');

        if (empty($urlServices)) {
            Log::warning('Konfigurasi API database penjualan belum lengkap', [
                'nomor_rangka' => $nomorRangka,
            ]);
            return null;
        }

        $secret = config('services.riwayat_service.secret');
        $token = md5(date('Y_m_d') . $secret);
        $apiUrl = $urlServices . '?id=' . $nomorRangka;

        try {
            $response = Http::withoutVerifying()
                ->connectTimeout(self::RIWAYAT_CONNECT_TIMEOUT)
                ->timeout(self::RIWAYAT_TIMEOUT)
                ->withHeaders(['X-XSRF-TOKEN' => $token])
                ->get($apiUrl);
        } catch (ConnectionException $e) {
            Log::warning('Gagal konek ke API database penjualan', [
                'nomor_rangka' => $nomorRangka,
                'message' => $e->getMessage(),
            ]);
            return null;
        }

        $data = $this->_interpretRiwayatResponse($response, $nomorRangka);

        if ($data !== null) {
            Cache::put($cacheKey, $data, self::RIWAYAT_CACHE_TTL);
        }

        return $data;
    }

    /**
     * Validasi bentuk response API database penjualan. Null kalau gagal dengan
     * cara APAPUN (koneksi, status non-2xx, bukan list).
     */
    private function _interpretRiwayatResponse($response, string $nomorRangka): ?array
    {
        if (! $response instanceof Response) {
            Log::warning('Gagal konek ke API database penjualan', [
                'nomor_rangka' => $nomorRangka,
                'message' => is_object($response) ? get_class($response) : gettype($response),
            ]);
            return null;
        }

        if (!$response->successful()) {
            Log::warning('API database penjualan membalas status gagal', [
                'nomor_rangka' => $nomorRangka,
                'status' => $response->status(),
            ]);
            return null;
        }

        $data = $response->json();

        // Data servis yang valid harus berbentuk list (array numerik).
        // Kalau API eksternal membalas object error (mis. nomor rangka
        // tidak ditemukan), json_decode tetap menghasilkan array asosiatif
        // di PHP -- array_is_list() yang membedakan keduanya.
        if (!is_array($data) || !array_is_list($data)) {
            Log::warning('Bentuk response API database penjualan tidak sesuai ekspektasi', [
                'nomor_rangka' => $nomorRangka,
                'response' => $data,
            ]);
            return null;
        }

        return $data;
    }

    /**
     * Ambil riwayat servis untuk beberapa nomor rangka sekaligus.
     * Yang sudah ada di cache tidak memanggil API; sisanya diambil paralel
     * dengan Http::pool supaya daftar motor tidak menunggu timeout per motor.
     *
     * @param string[] $nomorRangkaList
     * @return array<string, ?array>
     */
    private function _fetchRiwayatServisBanyak(array $nomorRangkaList): array
    {
        $nomorRangkaList = array_values(array_unique($nomorRangkaList));
        $result = [];
        $missing = [];

        foreach ($nomorRangkaList as $nomorRangka) {
            $cached = Cache::get($this->_riwayatCacheKey($nomorRangka));

            if (is_array($cached)) {
                $result[$nomorRangka] = $cached;
            } else {
                $result[$nomorRangka] = null;
                $missing[] = $nomorRangka;
            }
        }

        if (empty($missing)) {
            return $result;
        }

        $urlServices = config('services.riwayat_service.url');

        if (empty($urlServices)) {
            Log::warning('Konfigurasi API database penjualan belum lengkap', [
                'jumlah_motor' => count($missing),
            ]);
            return $result;
        }

        $secret = config('services.riwayat_service.secret');
        $token = md5(date('Y_m_d') . $secret);

        try {
            $responses = Http::pool(function (Pool $pool) use ($missing, $urlServices, $token) {
                foreach ($missing as $index => $nomorRangka) {
                    $pool->as('m' . $index)
                        ->withoutVerifying()
                        ->connectTimeout(self::RIWAYAT_CONNECT_TIMEOUT)
                        ->timeout(self::RIWAYAT_TIMEOUT)
                        ->withHeaders(['X-XSRF-TOKEN' => $token])
                        ->get($urlServices . '?id=' . $nomorRangka);
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Gagal mengambil riwayat servis paralel', [
                'message' => $e->getMessage(),
            ]);
            return $result;
        }

        foreach ($missing as $index => $nomorRangka) {
            $data = $this->_interpretRiwayatResponse($responses['m' . $index] ?? null, $nomorRangka);

            if ($data !== null) {
                Cache::put($this->_riwayatCacheKey($nomorRangka), $data, self::RIWAYAT_CACHE_TTL);
                $result[$nomorRangka] = $data;
            }
        }

        return $result;
    }

    /**
     * Konversi tanggal dari API eksternal ke format Indonesia dengan aman.
     * Mengembalikan null (bukan melempar exception) kalau formatnya tidak
     * bisa di-parse, supaya satu tanggal rusak tidak menjatuhkan seluruh
     * response.
     */
    private function _formatTanggalAman(?string $tanggal): ?string
    {
        if (empty($tanggal)) {
            return null;
        }

        try {
            return Carbon::parse($tanggal)->translatedFormat('d F Y');
        } catch (\Throwable $e) {
            Log::warning('Gagal parse tanggal dari API database penjualan', [
                'tanggal' => $tanggal,
                'message' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Normalisasi odometer dari API eksternal. Nilai bisa berupa angka,
     * string angka, atau string dengan pemisah ribuan.
     */
    private function _parseMilage($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        $raw = trim((string) $value);

        // Angka murni tanpa pemisah ribuan.
        if (preg_match('/^\d+$/', $raw)) {
            return (int) $raw;
        }

        // Desimal murni, mis. 8920.5.
        if (preg_match('/^\d+\.\d{1,2}$/', $raw)) {
            return (int) (float) $raw;
        }

        // "8.920", "8,920 km", "8 920" -> 8920.
        $digits = preg_replace('/[^0-9]/', '', $raw);

        return $digits === '' ? null : (int) $digits;
    }

    /**
     * Ubah daftar part_id (JSON string) jadi daftar nama part, dengan
     * fallback aman kalau part_id kosong/rusak atau part tidak ditemukan
     * di MasterPart.
     */
    private function _resolvePartNames(?string $partIdJson): array
    {
        if (empty($partIdJson)) {
            return [];
        }

        $partIds = json_decode($partIdJson, true);
        if (!is_array($partIds)) {
            Log::warning('part_id dari API database penjualan bukan JSON array yang valid', [
                'part_id_raw' => $partIdJson,
            ]);
            return [];
        }

        return array_map(function ($partId) {
            $part = MasterPart::where('part_number', $partId)->first();
            return $part?->part_name ?? 'UNNAME PART';
        }, $partIds);
    }

    public function list()
    {
        $user = Auth::user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $getAllNomorRangka = NomorRangka::where('user_public_id', $user->id)->get();

        if ($getAllNomorRangka->isEmpty()) {
            return ApiResponse::error('Tidak ada motor terdaftar pada akun ini.', 404);
        }

        // Motor berstatus 'rejected' tidak pernah ada di API penjualan, jadi
        // tidak perlu dicek. Sisanya diambil paralel + cache per nomor rangka.
        $rangkaUntukRiwayat = $getAllNomorRangka
            ->filter(fn ($item) => $item->status_verifikasi !== 'rejected')
            ->pluck('nomor_rangka')
            ->all();

        $riwayatByRangka = $this->_fetchRiwayatServisBanyak($rangkaUntukRiwayat);

        $registeredMotors = $getAllNomorRangka->map(function ($item) use ($riwayatByRangka) {
            $riwayatServis = [];

            if ($item->status_verifikasi !== 'rejected') {
                $dataMentah = $riwayatByRangka[$item->nomor_rangka] ?? null;

                if ($dataMentah !== null) {
                    foreach ($dataMentah as $d) {
                        $riwayatServis[] = [
                            'service_id' => $d['id'] ?? '',
                            'tanggal_servis' => $d['event_walkin'] ?? '',
                            'milage' => $this->_parseMilage($d['milage'] ?? $d['mileage'] ?? null),
                        ];
                    }
                }
            }

            return [
                'motor_id' => (string) $item->id,
                'nama_model' => (string) $item->nama_model,
                'nomor_plat' => (string) $item->nomor_plat,
                'nomor_rangka' => (string) $item->nomor_rangka,
                'status_verifikasi' => $item->status_verifikasi,
                'warna' => $item->warna,
                'tahun' => $item->tahun,
                'pajak_stnk' => $item->pajak_stnk?->toDateString(),
                'servis_gratis_kuota' => $item->servis_gratis_kuota,
                'servis_gratis_terpakai' => $item->servis_gratis_terpakai,
                'riwayat_servis' => $riwayatServis,
            ];
        });

        return ApiResponse::success(
            'Daftar motor berhasil diambil',
            $registeredMotors
        );
    }

    public function getRiwayatServis($nomorRangka, $svsId)
    {
        $user = Auth::user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $motor = NomorRangka::where('nomor_rangka', $nomorRangka)
            ->where('user_public_id', $user->id)
            ->first();

        if (!$motor) {
            return ApiResponse::error('Motor tidak ditemukan atau tidak terdaftar pada akun ini.', 404);
        }

        $dataMentah = $this->_fetchRiwayatServisMentah($nomorRangka);

        if ($dataMentah === null) {
            // Beda pesan dengan "data servis tidak ditemukan" di bawah --
            // ini kegagalan mengambil data (API down/error), bukan memang
            // datanya tidak ada. 503 lebih tepat daripada 404 di sini.
            return ApiResponse::error(
                'Tidak dapat mengambil riwayat servis saat ini. Silakan coba lagi.',
                503
            );
        }

        $filtered = collect($dataMentah)->firstWhere('id', $svsId);

        if (!$filtered) {
            return ApiResponse::error('Data servis tidak ditemukan', 404);
        }

        $partNames = $this->_resolvePartNames($filtered['part_id'] ?? null);

        // Bersihkan data nested (karena svc_pac, svc_cost, dll dalam bentuk string JSON array)
        $paketList = json_decode($filtered['svc_pac'] ?? '', true) ?? [];
        $hargaList = json_decode($filtered['svc_cost'] ?? '', true) ?? [];
        $partQtyList = json_decode($filtered['part_qty'] ?? '', true) ?? [];
        $partHargaList = json_decode($filtered['part_cost'] ?? '', true) ?? [];

        // Format paket_servis
        $paketServis = [];
        foreach ($paketList as $index => $namaPaket) {
            $paketServis[] = [
                'nama_paket' => $namaPaket,
                'harga' => (int) ($hargaList[$index] ?? 0),
            ];
        }

        // Format part_terpakai
        $partTerpakai = [];
        foreach ($partNames as $index => $partName) {
            $partTerpakai[] = [
                'nama_part' => $partName,
                'jumlah' => (int) ($partQtyList[$index] ?? 0),
                'harga_total' => (int) (($partHargaList[$index] ?? 0) * ($partQtyList[$index] ?? 0)),
            ];
        }

        $tanggalServis = $this->_formatTanggalAman($filtered['event_invoice'] ?? null);

        return ApiResponse::success('Detail servis berhasil diambil', [
            'service_id' => $filtered['svc_id'] ?? '',
            'tanggal_servis' => $tanggalServis ?? '-',
            'nomor_invoice' => $filtered['invoice'] ?? '',
            'tempat_servis' => $filtered['nama_dealer'] ?? '',
            'kategori_servis' => $filtered['svc_cat'] ?? '',
            'mekanik' => $filtered['mechanic_name'] ?? '',
            'milage' => $this->_parseMilage($filtered['milage'] ?? $filtered['mileage'] ?? null),
            'paket_servis' => $paketServis,
            'part_terpakai' => $partTerpakai,
            'total_biaya' => (int) ($filtered['cost_total'] ?? 0),
        ]);
    }
}
