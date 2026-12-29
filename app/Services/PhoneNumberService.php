<?php

namespace App\Services;

class PhoneNumberService
{
    /**
     * Format nomor HP Indonesia yang diterima API. Dipakai bersama oleh
     * FormRequest dan service agar aturan ini hanya ada di satu tempat.
     */
    public const PATTERN = '/^(\+62|62|0)8[1-9][0-9]{7,10}$/';

    public static function normalize(string $phone): string
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);

        if (substr($phone, 0, 1) === '0') {
            $phone = '62' . substr($phone, 1);
        }

        return $phone;
    }

    /**
     * Cek cepat apakah input berbentuk nomor HP (bukan email/id), untuk
     * memilih kunci rate limit yang dinormalisasi.
     */
    public static function looksLikePhone(string $value): bool
    {
        return (bool) preg_match('/^\+?[0-9][0-9\s\-]{7,}$/', trim($value));
    }
}
