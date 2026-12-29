<?php

namespace App\Services\Motor;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifikasi otomatis kepemilikan motor lewat API database penjualan.
 *
 * Endpoint yang sama dengan riwayat servis (POST): body nomor_rangka + NIK,
 * response { success: true, data: { ditemukan: bool } }. Kunci X-XSRF-TOKEN
 * = md5(tanggal + secret), sama seperti pengambilan riwayat servis.
 */
class MotorOwnershipService
{
    public const OWNER = 'owner';
    public const NOT_OWNER = 'not_owner';
    public const UNAVAILABLE = 'unavailable';

    /**
     * Cek apakah nomor rangka tercatat atas NIK tersebut di data penjualan.
     *
     * NIK dan nomor rangka sengaja tidak ditulis ke log.
     */
    public function check(string $nomorRangka, string $nik): string
    {
        $url = (string) config('services.riwayat_service.url');
        $secret = (string) config('services.riwayat_service.secret');

        if ($url === '' || $secret === '') {
            Log::warning('Cek kepemilikan motor dilewati: konfigurasi API penjualan belum lengkap.');

            return self::UNAVAILABLE;
        }

        $token = md5(date('Y_m_d') . $secret);

        try {
            $response = Http::withoutVerifying()
                ->timeout(8)
                ->withHeaders([
                    'X-XSRF-TOKEN' => $token,
                    'Accept' => 'application/json',
                ])
                ->post($url, [
                    'nomor_rangka' => strtoupper(trim($nomorRangka)),
                    'nik' => trim($nik),
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Gagal konek ke API cek kepemilikan motor: ' . $e->getMessage());

            return self::UNAVAILABLE;
        } catch (Throwable $e) {
            Log::warning('Error cek kepemilikan motor: ' . $e->getMessage());

            return self::UNAVAILABLE;
        }

        if (!$response->successful()) {
            Log::warning('API cek kepemilikan motor membalas status gagal', [
                'status' => $response->status(),
            ]);

            return self::UNAVAILABLE;
        }

        $data = $response->json();

        if (
            !is_array($data)
            || ($data['success'] ?? false) !== true
            || !is_array($data['data'] ?? null)
            || !array_key_exists('ditemukan', $data['data'])
        ) {
            Log::warning('Bentuk response API cek kepemilikan motor tidak sesuai ekspektasi');

            return self::UNAVAILABLE;
        }

        return $data['data']['ditemukan'] === true
            ? self::OWNER
            : self::NOT_OWNER;
    }
}
