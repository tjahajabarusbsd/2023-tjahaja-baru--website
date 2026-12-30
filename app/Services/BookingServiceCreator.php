<?php

namespace App\Services;

use App\Models\BookingService;
use App\Models\NomorRangka;
use App\Models\UserPublic;
use App\Services\SkyVisitFeeService;
use Illuminate\Validation\ValidationException;

class BookingServiceCreator
{
  public function handle(array $data, UserPublic $user): BookingService
  {
    $motor = NomorRangka::where('id', $data['motor_id'])
      ->where('user_public_id', $user->id)
      ->where('status_verifikasi', 'verified')
      ->firstOrFail();

    $period = now()->format('ym');
    $bookingId = app(\App\Services\Sequence\DocumentNumberService::class)->next(
      'BKG',
      $period,
      function () use ($period) {
        $max = BookingService::where('booking_id', 'like', 'BKG' . $period . '%')->max('booking_id');

        return $max ? (int) substr((string) $max, -4) : 0;
      }
    );

    $type = $data['type'] ?? 'dealer';
    $dealerId = $data['dealer_id'] ?? null;
    $sky = null;

    if ($type === 'sky') {
      $sky = app(SkyVisitFeeService::class)->estimate(
        (float) $data['location_lat'],
        (float) $data['location_lng'],
      );

      if (!$sky['serviceable']) {
        throw ValidationException::withMessages([
          'location_lat' => $sky['message'],
        ]);
      }

      // Untuk SKY, dealer terdekat dipakai sebagai penanggung jawab kunjungan.
      $dealerId = $sky['dealer_id'];
    }

    $booking = BookingService::create([
      'user_id' => $user->id,
      'motor_id' => $data['motor_id'],
      'booking_id' => $bookingId,
      'dealer_id' => $dealerId,
      'menu_layanan' => $data['menu_layanan'],
      'permintaan_khusus' => $data['permintaan_khusus'] ?? null,
      'tanggal' => $data['tanggal'],
      'jam' => $data['jam'],
      'status' => 'pending',
      'type' => $type,
      'visit_fee' => $sky['visit_fee'] ?? null,
      'location_lat' => $data['location_lat'] ?? null,
      'location_lng' => $data['location_lng'] ?? null,
      'address' => $data['address'] ?? null,
      'address_note' => $data['address_note'] ?? null,
      'distance_km' => $sky['distance_km'] ?? null,
    ]);

    return $booking;
  }
}
