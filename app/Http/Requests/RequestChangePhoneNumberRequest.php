<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\PhoneNumberService;

/**
 * Validasi permintaan pengiriman OTP ke nomor HP baru.
 */
class RequestChangePhoneNumberRequest extends BaseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'new_phone_number' => [
                'required',
                'string',
                'regex:' . PhoneNumberService::PATTERN,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_phone_number.required' => 'Nomor HP baru wajib diisi',
            'new_phone_number.string' => 'Nomor HP baru harus berupa teks',
            'new_phone_number.regex' => 'Format nomor HP tidak valid',
        ];
    }
}
