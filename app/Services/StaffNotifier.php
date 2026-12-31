<?php

namespace App\Services;

use App\Models\BookingService;
use App\Models\BprCreditApplication;
use App\Models\MokasAd;
use App\Models\OrderMotor;
use App\Models\Referral;
use App\Models\UserPublic;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Notifikasi WhatsApp keluar ke staf (sales, sales mokas, BPR, CS) saat ada
 * transaksi baru. Nomor PIC sementara diambil dari .env lewat
 * config('services.whatsapp.*') dan boleh berisi beberapa nomor dipisah koma.
 *
 * Selalu best-effort: kegagalan WhatsApp hanya dicatat ke log whatsapp dan
 * tidak boleh menggagalkan submit user.
 */
class StaffNotifier
{
    public const CHANNEL_SALES = 'sales';
    public const CHANNEL_SALES_MOKAS = 'sales_mokas';
    public const CHANNEL_BPR = 'bpr';
    public const CHANNEL_CS = 'cs';

    public function __construct(private readonly WhatsAppService $whatsapp)
    {
    }

    /**
     * Daftar nomor penerima untuk satu channel (sudah dinormalisasi 62...).
     *
     * @return string[]
     */
    public function recipients(string $channel): array
    {
        $raw = (string) config('services.whatsapp.' . $this->configKey($channel), '');

        return array_values(array_unique(array_filter(array_map(
            fn ($number) => PhoneNumberService::normalize((string) $number),
            explode(',', $raw)
        ))));
    }

    public function orderMotorCreated(OrderMotor $order, ?UserPublic $user = null): void
    {
        $user = $user ?: $order->user;

        $lines = [
            'Pesanan motor baru',
            'No: ' . $order->order_id,
            'Nama: ' . ($user->name ?? '-'),
            'No HP: ' . ($user->phone_number ?? '-'),
            'Motor: ' . trim(($order->model ?? '-') . ' ' . ($order->warna ?? '')),
            'Pembayaran: ' . ($order->tipe_pembayaran === 'kredit' ? 'Kredit' : 'Cash'),
            'Waktu: ' . $this->formatDateTime($order->created_at),
            $this->orderMotorReferralLine($order),
        ];

        $this->send(self::CHANNEL_SALES, $this->compose($lines), [
            'type' => 'order_motor',
            'id' => $order->id,
        ]);
    }

    /**
     * Baris referral untuk pesan WA order motor (Jalur A).
     * Tampilkan kode + nama pengundang bila teman memakai kode referral dan
     * referral STU masih aktif (pending/qualified); selain itu "-".
     */
    private function orderMotorReferralLine(OrderMotor $order): string
    {
        $referral = Referral::with('referrer')
            ->where('referee_id', $order->user_public_id)
            ->where('type', Referral::TYPE_STU)
            ->whereIn('status', [Referral::STATUS_PENDING, Referral::STATUS_QUALIFIED])
            ->latest('id')
            ->first();

        if (! $referral) {
            return 'Referral: -';
        }

        $name = optional($referral->referrer)->name;

        return 'Referral: ' . $referral->code . ($name ? ' (' . $name . ')' : '');
    }

    public function mokasAdCreated(MokasAd $ad, ?UserPublic $user = null): void
    {
        $user = $user ?: $ad->user;

        $lines = [
            'Iklan motor bekas baru',
            'Kode: ' . $ad->ad_no,
            'Penjual: ' . ($user->name ?? '-'),
            'No HP: ' . ($user->phone_number ?? '-'),
            'Motor: ' . trim(($ad->merek_tipe ?? '-') . ' ' . $ad->tahun)
                . ' · ' . number_format((int) $ad->km, 0, ',', '.') . ' km',
            'Harga: Rp ' . number_format((int) $ad->harga, 0, ',', '.'),
            'Lokasi: ' . ($ad->lokasi ?? '-'),
            'Minta taksiran/tukar tambah: ' . ($ad->minta_taksiran ? 'Ya' : 'Tidak'),
            'BPKB atas nama sendiri: ' . ($ad->bpkb_nama_sendiri ? 'Ya' : 'Tidak'),
        ];

        $this->send(self::CHANNEL_SALES_MOKAS, $this->compose($lines), [
            'type' => 'mokas_ad',
            'id' => $ad->id,
        ]);
    }

    public function bprApplicationCreated(BprCreditApplication $application, ?UserPublic $user = null): void
    {
        $user = $user ?: $application->user;

        $lines = [
            'Pengajuan Dana Tunai baru',
            'No: ' . $application->application_no,
            'Nama: ' . ($user->name ?? '-'),
            'No HP: ' . ($user->phone_number ?? '-'),
            'Dana: Rp ' . number_format((int) $application->amount, 0, ',', '.'),
            'Tenor: ' . (int) $application->tenor . ' bulan',
            'Angsuran: Rp ' . number_format((int) $application->monthly_installment, 0, ',', '.'),
            'Jaminan: BPKB ' . ($application->collateral_type === 'mobil' ? 'Mobil' : 'Motor'),
        ];

        $this->send(self::CHANNEL_BPR, $this->compose($lines), [
            'type' => 'bpr_application',
            'id' => $application->id,
        ]);
    }

    public function bookingServiceCreated(BookingService $booking, ?UserPublic $user = null): void
    {
        $booking->loadMissing(['dealer', 'motor', 'user']);
        $user = $user ?: $booking->user;
        $isSky = $booking->type === 'sky';

        $motor = $booking->motor;
        $motorLabel = trim((optional($motor)->nama_model ?? '-')
            . ' ' . (optional($motor)->nomor_plat ?? ''));

        $lines = [
            $isSky ? 'Booking SKY (servis di rumah) baru' : 'Booking servis baru',
            'Kode: ' . $booking->booking_id,
            'Nama: ' . ($user->name ?? '-'),
            'No HP: ' . ($user->phone_number ?? '-'),
        ];

        if (! $isSky) {
            $lines[] = 'Dealer: ' . (optional($booking->dealer)->name_dealer ?? '-');
        }

        $lines[] = 'Motor: ' . $motorLabel;
        $lines[] = 'Jadwal: ' . $this->formatDate($booking->tanggal) . ' ' . ($booking->jam ?? '');
        $lines[] = 'Menu layanan: ' . ($booking->menu_layanan ?? '-');

        if ($isSky) {
            $lines[] = 'Alamat: ' . ($booking->address ?? '-');
            $lines[] = 'Patokan: ' . ($booking->address_note ?? '-');
            $lines[] = 'Jarak: ' . ($booking->distance_km !== null
                ? number_format((float) $booking->distance_km, 1, ',', '.') . ' km'
                : '-');
            $lines[] = 'Biaya kunjungan: Rp ' . number_format((float) ($booking->visit_fee ?? 0), 0, ',', '.');
        }

        if (! empty($booking->permintaan_khusus)) {
            $lines[] = 'Catatan: ' . $booking->permintaan_khusus;
        }

        $this->send(self::CHANNEL_CS, $this->compose($lines), [
            'type' => 'booking_service',
            'id' => $booking->id,
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function send(string $channel, string $message, array $context = []): void
    {
        // Provider template menolak newline/tab dan >4 spasi berturut-turut.
        $message = $this->sanitize($message);
        $phones = $this->recipients($channel);

        if ($phones === []) {
            Log::channel('whatsapp')->warning('Staff notifier: nomor penerima belum diatur', [
                'channel' => $channel,
            ] + $context);

            return;
        }

        foreach ($phones as $phone) {
            try {
                $this->whatsapp->send($phone, $message);

                Log::channel('whatsapp')->info('Staff notifier terkirim', [
                    'channel' => $channel,
                    'phone' => $phone,
                ] + $context);
            } catch (Throwable $e) {
                Log::channel('whatsapp')->warning('Staff notifier gagal', [
                    'channel' => $channel,
                    'phone' => $phone,
                    'error' => $e->getMessage(),
                ] + $context);
            }
        }
    }

    /**
     * Susun pesan menjadi satu baris (gaya ConsultationController/ContactController):
     * "Judul. Field: nilai, Field: nilai, ...".
     *
     * @param string[] $lines
     */
    private function compose(array $lines): string
    {
        $title = array_shift($lines);

        return $title . '. ' . implode(', ', $lines) . '.';
    }

    /**
     * Bersihkan whitespace agar lolos validasi parameter template WA.
     */
    private function sanitize(string $message): string
    {
        $message = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $message);

        return trim((string) preg_replace('/ {2,}/', ' ', $message));
    }

    private function configKey(string $channel): string
    {
        return match ($channel) {
            self::CHANNEL_SALES => 'sales_number',
            self::CHANNEL_SALES_MOKAS => 'sales_mokas_number',
            self::CHANNEL_BPR => 'bpr_number',
            self::CHANNEL_CS => 'cs_number',
            default => throw new InvalidArgumentException('Channel notifier tidak dikenal: ' . $channel),
        };
    }

    private function formatDateTime($value): string
    {
        if (! $value) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format('d/m/Y H:i');
        } catch (Throwable $e) {
            return (string) $value;
        }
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
