<?php

namespace App\Services\Booking;

use App\Models\BookingService;
use App\Services\PhoneNumberService;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * WA transaksional booking servis ke konsumen (K4):
 * - confirmed  : booking dikonfirmasi dealer (admin / sinkron DPACK)
 * - cancelled  : booking dibatalkan
 * - reminderH1 : pengingat H-1 sebelum jadwal servis
 *
 * Best-effort: kegagalan WA hanya dicatat ke log whatsapp dan tidak
 * menggagalkan aksi. Pesan satu baris (provider template menolak newline/tab).
 */
class BookingWhatsAppNotifier
{
    public function __construct(private readonly WhatsAppService $whatsapp)
    {
    }

    public function confirmed(BookingService $booking): void
    {
        $this->send($booking, 'confirmed');
    }

    public function cancelled(BookingService $booking): void
    {
        $this->send($booking, 'cancelled');
    }

    public function reminderH1(BookingService $booking): void
    {
        $this->send($booking, 'reminder_h1');
    }

    private function send(BookingService $booking, string $event): void
    {
        try {
            $booking->loadMissing(['user', 'motor', 'dealer']);

            $user = $booking->user;
            $phone = $user ? PhoneNumberService::normalize((string) $user->phone_number) : '';

            if ($phone === '') {
                Log::channel('whatsapp')->warning('WA booking dilewati: nomor HP kosong', [
                    'booking_id' => $booking->id,
                    'event' => $event,
                ]);

                return;
            }

            $message = $this->buildMessage($booking, $event);

            if ($message === '') {
                return;
            }

            $this->whatsapp->send($phone, $message);

            Log::channel('whatsapp')->info('WA booking terkirim', [
                'booking_id' => $booking->id,
                'event' => $event,
                'phone' => $phone,
            ]);
        } catch (Throwable $e) {
            Log::channel('whatsapp')->warning('WA booking gagal', [
                'booking_id' => $booking->id,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildMessage(BookingService $booking, string $event): string
    {
        $user = $booking->user;
        $motor = $booking->motor;
        $isSky = ($booking->type ?? 'dealer') === 'sky';

        $motorLabel = trim((optional($motor)->nama_model ?? '-')
            . (filled(optional($motor)->nomor_plat) ? ' (' . $motor->nomor_plat . ')' : ''));

        $tempat = $isSky
            ? 'SKY (servis di rumah)'
            : (optional($booking->dealer)->name_dealer ?? '-');

        $jadwal = $this->formatDate($booking->tanggal) . ' ' . ($booking->jam ?? '');
        $kode = $booking->booking_id;
        $nama = $user->name ?? '-';

        $lines = match ($event) {
            'confirmed' => [
                'Booking servis dikonfirmasi',
                "Kode: {$kode}",
                "Nama: {$nama}",
                "Motor: {$motorLabel}",
                "Lokasi: {$tempat}",
                "Jadwal: {$jadwal}",
                'Sampai jumpa di dealer',
            ],
            'cancelled' => [
                'Booking servis dibatalkan',
                "Kode: {$kode}",
                "Nama: {$nama}",
                "Motor: {$motorLabel}",
                "Lokasi: {$tempat}",
                "Jadwal: {$jadwal}",
                'Silakan buat booking baru bila masih membutuhkan servis',
            ],
            'reminder_h1' => [
                'Pengingat servis besok',
                "Kode: {$kode}",
                "Nama: {$nama}",
                "Motor: {$motorLabel}",
                "Lokasi: {$tempat}",
                "Jadwal: {$jadwal}",
                'Mohon datang tepat waktu',
            ],
            default => [],
        };

        if ($lines === []) {
            return '';
        }

        $title = array_shift($lines);

        return $this->sanitize($title . '. ' . implode(', ', $lines) . '.');
    }

    private function sanitize(string $message): string
    {
        $message = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $message);

        return trim((string) preg_replace('/ {2,}/', ' ', $message));
    }

    private function formatDate($value): string
    {
        if (! $value) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (Throwable $e) {
            return (string) $value;
        }
    }
}
