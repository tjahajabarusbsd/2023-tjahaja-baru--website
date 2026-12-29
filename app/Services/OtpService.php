<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\PhoneChangeRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use App\Exceptions\WhatsAppSendException;
use Exception;

class OtpService
{
    /** Panjang kode OTP. 6 digit = 1.000.000 kemungkinan. */
    public const OTP_LENGTH = 6;

    /** Maksimal percobaan salah untuk satu kode OTP sebelum kode hangus. */
    public const MAX_ATTEMPTS = 5;

    /** Masa berlaku kode OTP (menit). */
    public const EXPIRY_MINUTES = 5;

    /** Pesan saat batas percobaan salah untuk satu kode tercapai. */
    public const LOCKED_MESSAGE = 'Kode OTP salah. Batas percobaan tercapai. Silakan minta kode OTP baru.';

    /** Hasil checkOtp(). */
    public const RESULT_OK = 'ok';
    public const RESULT_MISSING = 'missing';
    public const RESULT_EXPIRED = 'expired';
    public const RESULT_WRONG = 'wrong';
    public const RESULT_LOCKED = 'locked';

    protected int $otpLength = self::OTP_LENGTH;
    protected int $expiryMinutes = self::EXPIRY_MINUTES;

    protected $whatsAppService;

    public function __construct(WhatsAppService $whatsAppService)
    {
        $this->whatsAppService = $whatsAppService;
    }

    public function generateOtp(): string
    {
        $otp = '';

        for ($i = 0; $i < $this->otpLength; $i++) {
            $otp .= (string) random_int(0, 9);
        }

        return $otp;
    }

    /**
     * Periksa OTP pada record (UserPublic atau PhoneChangeRequest):
     * kosong/kedaluwarsa/salah/terkunci. Menghitung percobaan salah dan
     * menghanguskan OTP saat mencapai MAX_ATTEMPTS.
     *
     * @param object $record model dengan kolom otp, otp_expires_at, otp_attempts
     * @return string salah satu konstanta RESULT_*
     */
    public function checkOtp($record, string $otp): string
    {
        if (!$record->otp || !$record->otp_expires_at) {
            return self::RESULT_MISSING;
        }

        if ($record->otp_expires_at->isPast()) {
            $record->update([
                'otp' => null,
                'otp_expires_at' => null,
                'otp_attempts' => 0,
            ]);

            return self::RESULT_EXPIRED;
        }

        if (Hash::check($otp, $record->otp)) {
            return self::RESULT_OK;
        }

        $attempts = (int) ($record->otp_attempts ?? 0) + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $record->update([
                'otp' => null,
                'otp_expires_at' => null,
                'otp_attempts' => self::MAX_ATTEMPTS,
            ]);

            return self::RESULT_LOCKED;
        }

        $record->update(['otp_attempts' => $attempts]);

        return self::RESULT_WRONG;
    }

    public function hashOtp(string $otp): string
    {
        return Hash::make($otp);
    }

    public function expiryTime(): Carbon
    {
        return Carbon::now()->addMinutes($this->expiryMinutes);
    }

    public function getExpirySeconds(): int
    {
        return $this->expiryMinutes * 60;
    }

    public function buildMessage(string $otp): string
    {
        return "Kode OTP Anda adalah: *{$otp}*. "
            . "Berlaku {$this->expiryMinutes} menit. Jangan bagikan ke siapa pun.";
    }

    public function sendOtp($user, string $type, string $phone)
    {
        $otpPlain = $this->generateOtp();
        $otpHash = $this->hashOtp($otpPlain);
        $expiry = $this->expiryTime();
        $message = $this->buildMessage($otpPlain);

        // Kirim WA DULU. Kalau gagal, WhatsAppSendException dilempar
        // dan kita tidak akan pernah sampai ke DB::transaction di bawah.
        // last_otp_sent_at pun tidak ter-update kalau gagal, jadi user bisa
        // langsung coba lagi tanpa kena rate limit palsu.
        $this->whatsAppService->send($phone, $message);

        DB::transaction(function () use ($user, $type, $phone, $otpHash, $expiry) {

            if ($type === 'register' || $type === 'forgot_password') {
                $user->update([
                    'otp' => $otpHash,
                    'otp_expires_at' => $expiry,
                    'otp_attempts' => 0,
                    'last_otp_sent_at' => now(),
                ]);
            }

            if ($type === 'change_phone') {
                PhoneChangeRequest::updateOrCreate(
                    ['user_public_id' => $user->id],
                    [
                        'new_phone_number' => $phone,
                        'otp' => $otpHash,
                        'otp_expires_at' => $expiry,
                        'otp_attempts' => 0,
                        'last_otp_sent_at' => now(),
                        'status' => 'pending',
                    ]
                );
            }
        });
    }
}
