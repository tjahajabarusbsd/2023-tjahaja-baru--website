<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\PhoneNumberService;

/**
 * Validasi verifikasi OTP perubahan nomor HP.
 */
class VerifyChangePhoneNumberRequest extends BaseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone_number' => [
                'required',
                'string',
                'regex:' . PhoneNumberService::PATTERN,
            ],
            'otp' => ['required', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone_number.required' => 'Nomor handphone wajib diisi',
            'phone_number.string' => 'Nomor handphone harus berupa teks',
            'phone_number.regex' => 'Format nomor handphone tidak valid',
            'otp.required' => 'Kode OTP wajib diisi',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka',
        ];
    }
}
