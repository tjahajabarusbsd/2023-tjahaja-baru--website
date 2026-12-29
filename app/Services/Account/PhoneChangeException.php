<?php

declare(strict_types=1);

namespace App\Services\Account;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis pada alur ganti nomor HP.
 *
 * Membawa HTTP status code supaya controller tidak perlu memetakan
 * kondisi bisnis ke status code satu per satu.
 */
final class PhoneChangeException extends RuntimeException
{
    private function __construct(
        string $message,
        private int $statusCode = 400
    ) {
        parent::__construct($message);
    }

    public static function sameNumber(): self
    {
        return new self('Nomor HP baru sama dengan nomor saat ini');
    }

    public static function alreadyUsed(): self
    {
        return new self('Nomor HP baru sudah digunakan.');
    }

    public static function noActiveRequest(): self
    {
        return new self('Tidak ada proses perubahan nomor HP.');
    }

    public static function notMatching(): self
    {
        return new self('Nomor tidak sesuai dengan permintaan perubahan.');
    }

    public static function notAvailable(): self
    {
        return new self('Kode OTP sudah tidak berlaku.');
    }

    public static function expired(): self
    {
        return new self('Kode OTP telah kadaluarsa.');
    }

    public static function invalidOtp(): self
    {
        return new self('Kode OTP tidak valid.');
    }

    public static function otpLocked(): self
    {
        return new self('Kode OTP salah. Batas percobaan tercapai. Silakan minta kode OTP baru.', 429);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}
