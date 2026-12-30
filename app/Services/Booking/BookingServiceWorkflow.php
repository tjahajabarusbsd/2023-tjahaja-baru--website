<?php

namespace App\Services\Booking;

use App\Models\BookingService;
use App\Models\UserPublic;
use App\Services\BookingServiceCreator;
use App\Services\N8n\N8nWebhookClient;
use App\Services\StaffNotifier;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BookingServiceWorkflow
{
  public function __construct(
    private BookingServiceCreator $creator,
    private N8nWebhookClient $n8nClient,
    private StaffNotifier $staffNotifier
  ) {
  }

  public function create(UserPublic $user, array $data): BookingService
  {
    Log::info('Booking store request received', [
      'user_id' => $user->id,
      'motor_id' => $data['motor_id'],
      'dealer_id' => $data['dealer_id'] ?? null,
      'type' => $data['type'] ?? 'dealer',
      'tanggal' => $data['tanggal'],
      'jam' => $data['jam'],
      'menu_layanan' => $data['menu_layanan'],
    ]);

    $booking = DB::transaction(function () use ($user, $data) {
      // Kunci baris user agar dua request bersamaan tidak sama-sama lolos
      // pengecekan booking aktif.
      UserPublic::whereKey($user->id)->lockForUpdate()->first();

      // Cek SEMUA booking aktif milik user, bukan hanya booking terakhir.
      $activeBooking = BookingService::where('user_id', $user->id)
        ->whereIn('status', BookingService::ACTIVE_STATUSES)
        ->orderByDesc('id')
        ->first();

      if ($activeBooking) {
        Log::info('Booking rejected - user still has active booking', [
          'user_id' => $user->id,
          'active_booking_id' => $activeBooking->id,
          'active_booking_code' => $activeBooking->booking_id,
          'active_booking_status' => $activeBooking->status,
        ]);

        throw new ActiveBookingException($activeBooking);
      }

      return $this->creator->handle($data, $user);
    });

    Log::info('Booking saved to database', [
      'booking_id' => $booking->id,
      'booking_code' => $booking->booking_id,
      'user_id' => $booking->user_id,
      'status' => $booking->status,
    ]);

    // Notifikasi WA ke CS untuk booking dealer maupun SKY (best-effort).
    try {
      $this->staffNotifier->bookingServiceCreated($booking, $user);
    } catch (Exception $e) {
      Log::channel('whatsapp')->warning('Staff notifier booking gagal', [
        'booking_id' => $booking->booking_id,
        'error' => $e->getMessage(),
      ]);
    }

    if ($booking->type === 'sky') {
      // SKY bukan booking dealer, jadi tidak diteruskan ke N8n/DPACK.
      // Antrean kunjungan diproses CS dari data booking_services.
      Log::info('SKY booking saved - not sent to N8n', [
        'booking_id' => $booking->id,
        'user_id' => $user->id,
        'visit_fee' => $booking->visit_fee,
      ]);

      return $booking;
    }

    if (!config('services.n8n.enabled')) {
      Log::info('N8n disabled - booking not sent to N8n', [
        'booking_id' => $booking->id,
        'user_id' => $user->id,
      ]);

      return $booking;
    }

    Log::info('Attempting to send booking to N8n', [
      'booking_id' => $booking->id,
      'user_id' => $user->id,
    ]);

    try {
      $this->n8nClient->sendBooking($booking);

      Log::info('Booking sent to N8n', [
        'booking_id' => $booking->id,
        'user_id' => $user->id,
      ]);
    } catch (Exception $e) {
      Log::error('Failed to send booking to N8n - booking already saved', [
        'booking_id' => $booking->id,
        'user_id' => $user->id,
        'error_message' => $e->getMessage(),
        'error_file' => $e->getFile(),
        'error_line' => $e->getLine(),
      ]);
    }

    return $booking;
  }
}
