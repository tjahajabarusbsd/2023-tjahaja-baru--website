<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\MokasAd;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MokasAdController extends Controller
{
    /**
     * POST /api/v1/mokas-ads  (multipart/form-data)
     *
     * Wajib login. Minimal 3 foto dari 6 slot: depan, samping_kiri,
     * samping_kanan, belakang, odometer, mesin.
     */
    public function store(Request $request): JsonResponse
    {
        $user = auth()->user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        if (! app(\App\Services\Identity\IdentityVerificationService::class)->isVerified($user)) {
            return ApiResponse::error(\App\Services\Identity\IdentityVerificationService::GATE_MOKAS_MESSAGE, 403);
        }

        $request->validate([
            'merek_tipe' => ['required', 'string', 'max:255'],
            'tahun' => ['required', 'integer', 'min:1950', 'max:2100'],
            'km' => ['required', 'integer', 'min:0', 'max:2000000'],
            'pajak_stnk' => ['nullable', 'date'],
            'harga' => ['required', 'integer', 'min:100000'],
            'lokasi' => ['required', 'string', 'max:150'],
            'bpkb_nama_sendiri' => ['required', 'boolean'],
            'minta_taksiran' => ['required', 'boolean'],
            'blur_plat' => ['nullable', 'boolean'],
            'foto' => ['required', 'array', 'min:3'],
            'foto.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'setuju_kepemilikan' => ['accepted'],
            'setuju_data' => ['accepted'],
            'setuju_tanggung_jawab' => ['accepted'],
            'setuju_tanpa_dp' => ['accepted'],
        ], [
            'merek_tipe.required' => 'Merek dan tipe motor wajib diisi.',
            'tahun.required' => 'Tahun motor wajib diisi.',
            'km.required' => 'Kilometer wajib diisi.',
            'harga.required' => 'Harga yang diminta wajib diisi.',
            'lokasi.required' => 'Kota dan kecamatan wajib diisi.',
            'foto.required' => 'Unggah minimal 3 foto motor.',
            'foto.min' => 'Unggah minimal 3 foto motor.',
            'foto.*.image' => 'Semua foto harus berupa gambar.',
            'foto.*.max' => 'Ukuran tiap foto maksimal 5 MB.',
            'setuju_kepemilikan.accepted' => 'Pernyataan kepemilikan motor wajib dicentang.',
            'setuju_data.accepted' => 'Pernyataan data & foto wajib dicentang.',
            'setuju_tanggung_jawab.accepted' => 'Pernyataan tanggung jawab iklan wajib dicentang.',
            'setuju_tanpa_dp.accepted' => 'Pernyataan tidak minta pembayaran di muka wajib dicentang.',
        ]);

        // Hanya slot foto yang dikenal form yang diterima.
        $fotoMasuk = array_intersect_key(
            $request->file('foto') ?? [],
            array_flip(MokasAd::SLOT_FOTO)
        );

        if (count($fotoMasuk) < 3) {
            return ApiResponse::error('Unggah minimal 3 foto motor.', 422);
        }

        $foto = [];
        foreach ($fotoMasuk as $slot => $file) {
            if (!$file) {
                continue;
            }

            $stored = $file->store('mokas-ads/' . $user->id, 'uploads');

            if ($stored) {
                $foto[$slot] = 'uploads/' . $stored;
            }
        }

        if (count($foto) < 3) {
            return ApiResponse::error('Unggah minimal 3 foto motor.', 422);
        }

        $period = now('Asia/Jakarta')->format('ym');
        $adNo = app(\App\Services\Sequence\DocumentNumberService::class)->next(
            'IKL',
            $period,
            function () use ($period) {
                $max = MokasAd::where('ad_no', 'like', 'IKL' . $period . '%')->max('ad_no');

                return $max ? (int) substr((string) $max, -4) : 0;
            }
        );

        $ad = MokasAd::create([
            'ad_no' => $adNo,
            'user_public_id' => $user->id,
            'merek_tipe' => $request->input('merek_tipe'),
            'tahun' => (int) $request->input('tahun'),
            'km' => (int) $request->input('km'),
            'pajak_stnk' => $request->input('pajak_stnk') ?: null,
            'harga' => (int) $request->input('harga'),
            'lokasi' => $request->input('lokasi'),
            'bpkb_nama_sendiri' => $request->boolean('bpkb_nama_sendiri'),
            'minta_taksiran' => $request->boolean('minta_taksiran'),
            'blur_plat' => $request->boolean('blur_plat'),
            'foto' => $foto,
            'setuju_kepemilikan' => true,
            'setuju_data' => true,
            'setuju_tanggung_jawab' => true,
            'setuju_tanpa_dp' => true,
            'status' => 'pending',
        ]);

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => MokasAd::class,
            'source_id' => $ad->id,
            'category' => 'Iklan',
            'title' => 'Iklan motor bekas diterima',
            'description' => "Iklan {$adNo} ({$ad->merek_tipe}) sedang ditinjau tim THETA.",
            'is_read' => false,
        ]);

        try {
            app(\App\Services\StaffNotifier::class)->mokasAdCreated($ad, $user);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notifier iklan mokas gagal', ['error' => $e->getMessage()]);
        }

        return ApiResponse::success('Iklan berhasil dikirim dan sedang ditinjau.', $this->format($ad));
    }

    /**
     * GET /api/v1/mokas-ads/mine
     */
    public function mine(): JsonResponse
    {
        $user = auth()->user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $ads = MokasAd::with('listing')
            ->where('user_public_id', $user->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (MokasAd $ad) => $this->format($ad));

        return ApiResponse::success('Daftar iklan berhasil diambil', $ads);
    }

    private function format(MokasAd $ad): array
    {
        return [
            'id' => $ad->id,
            'ad_no' => $ad->ad_no,
            'merek_tipe' => $ad->merek_tipe,
            'tahun' => $ad->tahun,
            'km' => $ad->km,
            'pajak_stnk' => $ad->pajak_stnk?->toDateString(),
            'harga' => $ad->harga,
            'lokasi' => $ad->lokasi,
            'bpkb_nama_sendiri' => $ad->bpkb_nama_sendiri,
            'minta_taksiran' => $ad->minta_taksiran,
            'blur_plat' => $ad->blur_plat,
            'status' => $ad->status,
            // true bila permohonan disetujui dan unitnya sudah tampil di daftar API mokas.
            'tampil_di_daftar' => $ad->status === 'sukses'
                && $ad->listing !== null
                && (bool) $ad->listing->tersedia,
            'unit_id' => $ad->listing?->external_id,
            'poin_diberikan' => $ad->poin_diberikan,
            'catatan_admin' => $ad->catatan_admin,
            'foto' => collect(MokasAd::SLOT_FOTO)
                ->mapWithKeys(fn (string $slot) => [$slot => $ad->fotoUrl($slot)])
                ->all(),
            'created_at' => $ad->created_at?->toIso8601String(),
        ];
    }
}
