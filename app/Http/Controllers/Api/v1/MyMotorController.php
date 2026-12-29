<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\MyMotorRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Client\ConnectionException;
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

            app(FcmService::class)->send(
                $user->fcm_token,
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
    private function _fetchRiwayatServisMentah(string $nomorRangka): ?array
    {
        $urlServices = config('services.riwayat_service.url');
        $apiUrl = $urlServices . '?id=' . $nomorRangka;
        $secret = config('services.riwayat_service.secret');
        $now = date('Y_m_d');
        $token = md5($now . $secret);

        try {
            $response = Http::withoutVerifying()
                ->timeout(10)
                ->withHeaders(['X-XSRF-TOKEN' => $token])
                ->get($apiUrl);
        } catch (ConnectionException $e) {
            Log::warning('Gagal konek ke API database penjualan', [
                'nomor_rangka' => $nomorRangka,
                'message' => $e->getMessage(),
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

        $registeredMotors = $getAllNomorRangka->map(function ($item) {
            $riwayatServis = [];

            // Motor berstatus 'reject' ditolak manual dari dashboard admin --
            // nomor rangkanya tidak akan pernah tercatat di database
            // penjualan, jadi tidak perlu (dan tidak akan pernah berhasil)
            // dicek ke API eksternal. Skip supaya tidak boros API call dan
            // tidak menghasilkan warning log palsu di production.
            if ($item->status_verifikasi !== 'rejected') {
                $dataMentah = $this->_fetchRiwayatServisMentah($item->nomor_rangka);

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
