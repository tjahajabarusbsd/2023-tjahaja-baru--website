<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\MokasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Daftar motor bekas (mokas). Pengambilan data, penggabungan harga dari
 * database sendiri, dan cache-nya ada di MokasService.
 */
class MokasController extends Controller
{
    public function __construct(private MokasService $service) {}

    /**
     * GET /api/v1/mokas?merek=HONDA&tahun_min=2020
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'merek' => ['nullable', 'string', 'max:50'],
            'tahun_min' => ['nullable', 'integer', 'min:1950', 'max:2100'],
        ]);

        $payload = $this->service->daftar(
            filled($data['merek'] ?? null) ? (string) $data['merek'] : null,
            isset($data['tahun_min']) ? (int) $data['tahun_min'] : null,
        );

        if ($payload === null) {
            return ApiResponse::error(
                'Tidak dapat mengambil data motor bekas saat ini. Silakan coba lagi.',
                503
            );
        }

        // Token opsional: tamu tetap bisa melihat daftar, user login mendapat is_mine.
        $payload = $this->service->tandaiMilikPermohonan($payload, Auth::guard('user_public')->user());

        return ApiResponse::success('Daftar motor bekas berhasil diambil', $payload);
    }

    /**
     * GET /api/v1/mokas/{id}
     */
    public function show(int $id): JsonResponse
    {
        $payload = $this->service->payloadPublik();

        if ($payload === null) {
            return ApiResponse::error(
                'Tidak dapat mengambil data motor bekas saat ini. Silakan coba lagi.',
                503
            );
        }

        $payload = $this->service->tandaiMilikPermohonan($payload, Auth::guard('user_public')->user());

        $waNumber = app(\App\Services\StaffNotifier::class)
            ->recipients(\App\Services\StaffNotifier::CHANNEL_SALES_MOKAS)[0] ?? null;

        foreach ($payload['rows'] as $row) {
            if (($row['id'] ?? null) === $id) {
                // Nomor WA tombol "Tanya unit" diambil dari NO_SALES_MOKAS.
                $row['whatsapp_number'] = $waNumber;

                return ApiResponse::success('Detail motor bekas berhasil diambil', $row);
            }
        }

        return ApiResponse::error('Unit motor bekas tidak ditemukan.', 404);
    }
}
