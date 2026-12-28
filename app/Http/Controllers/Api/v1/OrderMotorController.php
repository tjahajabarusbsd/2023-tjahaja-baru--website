<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\OrderMotor;
use App\Helpers\ApiResponse;
use App\Services\OrderMotor\OrderMotorNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderMotorController extends Controller
{
  public function index(Request $request)
  {
    try {
      $userPublicId = Auth::user()->id;

      $pesanan = OrderMotor::with(['variant.group'])
        ->where('user_public_id', $userPublicId)
        ->orderByDesc('created_at')
        ->get()
        ->map(fn (OrderMotor $order) => $this->format($order))
        ->values();

      return ApiResponse::success('Riwayat pemesanan berhasil diambil', $pesanan);
    } catch (\Throwable $e) {
      return ApiResponse::error('Gagal mengambil riwayat pemesanan: ' . $e->getMessage());
    }
  }

  public function show(Request $request, string $orderId)
  {
    try {
      $userPublicId = Auth::user()->id;

      $pesanan = OrderMotor::with(['variant.group'])
        ->where('user_public_id', $userPublicId)
        ->where(function ($query) use ($orderId) {
          $query->where('order_id', $orderId);
          if (ctype_digit((string) $orderId)) {
            $query->orWhere('id', (int) $orderId);
          }
        })
        ->first();

      if (!$pesanan) {
        return ApiResponse::error('Pesanan tidak ditemukan', 404);
      }

      return ApiResponse::success('Detail pesanan berhasil diambil', $this->format($pesanan));
    } catch (\Throwable $e) {
      return ApiResponse::error('Gagal mengambil detail pesanan: ' . $e->getMessage());
    }
  }

  public function cancel(Request $request, string $orderId)
  {
    try {
      $user = Auth::user();
      $userPublicId = $user->id;

      $result = DB::transaction(function () use ($orderId, $userPublicId) {
        $pesanan = OrderMotor::where('user_public_id', $userPublicId)
          ->where(function ($query) use ($orderId) {
            $query->where('order_id', $orderId);
            if (ctype_digit((string) $orderId)) {
              $query->orWhere('id', (int) $orderId);
            }
          })
          ->lockForUpdate()
          ->first();

        if (!$pesanan) {
          return ['state' => 'not_found'];
        }

        if ($pesanan->status !== 'pending') {
          Log::channel('order_motor')->warning('Percobaan cancel pesanan ditolak', [
            'order_id' => $pesanan->order_id,
            'user_public_id' => $userPublicId,
            'status_saat_ini' => $pesanan->status,
          ]);
          return ['state' => 'not_cancellable', 'order' => $pesanan];
        }

        $statusSebelum = $pesanan->status;
        $pesanan->status = 'cancelled';
        $pesanan->save();

        Log::channel('order_motor')->info('Pesanan dibatalkan user', [
          'order_id' => $pesanan->order_id,
          'user_public_id' => $userPublicId,
          'status_sebelum' => $statusSebelum,
          'status_sesudah' => 'cancelled',
        ]);

        return ['state' => 'cancelled', 'order' => $pesanan];
      });

      if ($result['state'] === 'not_found') {
        return ApiResponse::error('Pesanan tidak ditemukan', 404);
      }

      if ($result['state'] === 'not_cancellable') {
        return ApiResponse::error(
          'Pesanan tidak bisa dibatalkan karena statusnya sudah ' . $result['order']->statusLabel() . '.',
          400
        );
      }

      /** @var OrderMotor $pesanan */
      $pesanan = $result['order']->load(['variant.group']);

      // Beri tahu user (notifikasi + FCM) sama seperti pembatalan oleh admin.
      try {
        app(OrderMotorNotificationService::class)->sendStatusNotification($user, $pesanan, 'cancelled');
      } catch (\Throwable $e) {
        Log::channel('order_motor')->warning('Notifikasi pembatalan pesanan gagal dikirim', [
          'order_id' => $pesanan->order_id,
          'error' => $e->getMessage(),
        ]);
      }

      return ApiResponse::success('Pesanan berhasil dibatalkan', $this->format($pesanan));
    } catch (\Throwable $e) {
      Log::channel('order_motor')->error('Gagal membatalkan pesanan', [
        'order_id' => $orderId,
        'error' => $e->getMessage(),
      ]);
      return ApiResponse::error('Gagal membatalkan pesanan: ' . $e->getMessage());
    }
  }

  /** Bentuk respons seragam untuk daftar & detail pesanan motor di PWA. */
  private function format(OrderMotor $order): array
  {
    return $order->toApiArray();
  }
}
