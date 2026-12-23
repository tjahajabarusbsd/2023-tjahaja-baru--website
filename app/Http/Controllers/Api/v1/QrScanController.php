<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\QrScanRequest;
use Illuminate\Database\QueryException;
use App\Models\Notification;
use App\Models\Qrcode;
use App\Models\QrScanLog;
use App\Services\Event\EventCheckinService;
use App\Services\PointService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Exception;

class QrScanController extends Controller
{
    public function scan(QrScanRequest $request)
    {
        return $this->processQr($request, 'scan');
    }

    public function manualInput(QrScanRequest $request)
    {
        return $this->processQr($request, 'manual');
    }

    private function getValidQr($kode)
    {
        $qrCode = Qrcode::aktif()
            ->where('kode', $kode)
            ->lockForUpdate()
            ->first();

        if (!$qrCode)
            throw new Exception('QR code tidak valid', 404);
        if (!$qrCode->masihBerlaku())
            throw new Exception('QR code tidak berlaku', 400);
        if (!$qrCode->hariAktif())
            throw new Exception('QR code tidak aktif hari ini', 400);
        if (!$qrCode->jamAktif())
            throw new Exception('QR code tidak aktif di jam ini', 400);

        return $qrCode;
    }

    private function validateLimit($qrCode, $user)
    {
        // cek max penggunaan global
        if (!$qrCode->maxPenggunaan()) {
            throw new Exception('Penggunaan sudah mencapai batas', 400);
        }

        // cek apakah user sudah pernah scan
        $alreadyScanned = QrScanLog::where('user_public_id', $user->id)
            ->where('qrcode_id', $qrCode->id)
            ->exists();

        if ($alreadyScanned) {
            throw new Exception('Anda sudah menggunakan kode ini', 400);
        }
    }

    private function validateKategori($qrCode, $user)
    {
        if (!$qrCode->category_id) {
            return; // tidak ada pembatasan kategori
        }

        $userModel = optional($user->nomorRangkas->first())->nama_model;

        if (!$userModel) {
            throw new Exception('Data motor tidak ditemukan', 400);
        }

        $matchedCategory = \App\Models\Category::matchCategoryByModelName($userModel);

        if (!$matchedCategory || $matchedCategory->id != $qrCode->category_id) {
            throw new Exception('QR ini tidak berlaku untuk tipe motor Anda', 403);
        }
    }

    private function validateLimitHarian($qrCode)
    {
        if (!$qrCode->max_penggunaan_harian) {
            return; // tidak ada batasan harian
        }

        $usageToday = QrScanLog::where('qrcode_id', $qrCode->id)
            ->whereDate('scanned_at', now()->toDateString())
            ->count();

        if ($usageToday >= $qrCode->max_penggunaan_harian) {
            throw new Exception('Kuota harian untuk promo ini sudah habis, coba lagi besok', 400);
        }
    }

    private function handleLink($qrCode, $user)
    {
        if (!$qrCode->redirect_url) {
            throw new Exception('Redirect URL tidak ditemukan', 500);
        }

        DB::commit();

        return ApiResponse::success('QR redirect.', [
            'type' => 'link',
            'redirect_url' => $qrCode->redirect_url,
            'nama_qrcode' => $qrCode->nama_qrcode,
            'merchant_name' => $qrCode->promo->merchant->title,

            'scan_id' => null,
            'user_name' => null,
            'usage_count' => null,
            'max_usage' => null,
            'waktu_scan' => null,
            'points_awarded' => 0,
            'points_balance' => app(PointService::class)->balance($user),
            'points_capped' => false,
        ]);
    }

    private function handleKode($qrCode, $user)
    {
        $this->validateLimit($qrCode, $user);
        $this->validateLimitHarian($qrCode);
        $this->validateKategori($qrCode, $user);

        $nextUsage = $qrCode->jumlah_penggunaan + 1;
        $scanCode = 'TRX-' . strtoupper(uniqid());

        $qrCode->increment('jumlah_penggunaan');

        try {
            $log = QrScanLog::create([
                'scan_code' => $scanCode,
                'user_public_id' => $user->id,
                'qrcode_id' => $qrCode->id,
                'usage_count' => $nextUsage,
                'max_usage' => $qrCode->max_penggunaan,
                'scanned_at' => now(),
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                throw new Exception('Anda sudah menggunakan kode ini', 400);
            }
            throw $e;
        }

        // Poin dari QR merchant (kolom qrcodes.poin). Scan log unik per
        // user+QR, jadi idempotency cukup memakai id log.
        $pointResult = [
            'awarded' => 0,
            'balance' => app(PointService::class)->balance($user),
            'capped' => false,
        ];

        if ((int) ($qrCode->poin ?? 0) > 0) {
            $merchant = optional($qrCode->promo)->merchant;

            $pointResult = app(PointService::class)->award(
                $user,
                (int) $qrCode->poin,
                PointService::RULE_QR_SCAN,
                [
                    'source' => $log,
                    'merchant_id' => optional($merchant)->id,
                    'idempotency_key' => 'qr:' . $log->id,
                    'activity_type' => 'QR Scan',
                    'title' => 'Scan QR ' . $qrCode->nama_qrcode,
                    'note' => $merchant
                        ? 'Scan QR di ' . $merchant->title
                        : 'Scan QR merchant',
                ]
            );
        }

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => QrScanLog::class,
            'source_id' => $log->id,
            'category' => 'QR Scan',
            'title' => 'Scan QR Berhasil',
            'description' => 'Promo ' . $qrCode->nama_qrcode . ' di ' . $qrCode->promo->merchant->title . ' berhasil digunakan.',
            'is_read' => false,
        ]);

        $quotaJustReachedToday = false;
        if ($qrCode->max_penggunaan_harian) {
            $usageTodayAfter = QrScanLog::where('qrcode_id', $qrCode->id)
                ->whereDate('scanned_at', now()->toDateString())
                ->count();

            $quotaJustReachedToday = $usageTodayAfter === (int) $qrCode->max_penggunaan_harian;
        }

        DB::commit();

        try {
            app(\App\Services\Loyalty\LoyaltyLevelService::class)->evaluate($user);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mengevaluasi level setelah scan QR', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }

        if ($quotaJustReachedToday) {
            event(new \App\Events\DailyQuotaReached($qrCode));
        }

        return ApiResponse::success('QR berhasil divalidasi.', [
            'type' => 'kode',
            'redirect_url' => null,
            'scan_id' => $scanCode,
            'nama_qrcode' => $qrCode->nama_qrcode,
            'merchant_name' => $qrCode->promo->merchant->title,
            'user_name' => $user->name,
            'usage_count' => $nextUsage,
            'max_usage' => $qrCode->max_penggunaan,
            'waktu_scan' => $log->scanned_at->format('d/m/Y H:i'),
            'points_awarded' => $pointResult['awarded'],
            'points_balance' => $pointResult['balance'],
            'points_capped' => $pointResult['capped'],
        ]);
    }

    public function processQr(QrScanRequest $request, $type)
    {
        // QR event (prefix EVT-) ditangani terpisah dari QR promo
        if (EventCheckinService::isEventCode($request->qr_code)) {
            try {
                $data = app(EventCheckinService::class)
                    ->checkin(Auth::user(), $request->qr_code);

                if (($data['points_awarded'] ?? 0) > 0) {
                    $message = 'Check-in event berhasil. +' . $data['points_awarded'] . ' Point.';
                } elseif (! empty($data['points_capped'])) {
                    $message = 'Check-in event berhasil, tetapi batas Point aktivitas harian sudah tercapai.';
                } else {
                    $message = 'Check-in event berhasil.';
                }

                return ApiResponse::success($message, $data);
            } catch (Exception $e) {
                return ApiResponse::error(
                    $e->getMessage() ?: 'Terjadi kesalahan',
                    $e->getCode() ?: 500
                );
            }
        }

        DB::beginTransaction();

        try {
            $user = Auth::user();
            $qrCode = $this->getValidQr($request->qr_code);

            if ($qrCode->tipe_qr === Qrcode::TIPE_LINK) {
                return $this->handleLink($qrCode, $user);
            }

            return $this->handleKode($qrCode, $user);
        } catch (Exception $e) {
            DB::rollBack();
            return ApiResponse::error(
                $e->getMessage() ?: 'Terjadi kesalahan',
                $e->getCode() ?: 500
            );
        }
    }
}
