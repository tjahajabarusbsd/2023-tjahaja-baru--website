<?php

namespace App\Http\Requests;

class MyMotorRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'nomor_rangka' => [
                'required',
                'string',
            ],
            'phone_number' => [
                'required',
                'string',
                'regex:/^(\+62|62|0)8[1-9][0-9]{7,10}$/',
            ],
            'nik' => [
                'required',
                'digits:16',
            ],
        ];
    }

    public function messages()
    {
        return [
            'nomor_rangka.required' => 'Nomor rangka wajib diisi.',
            'nomor_rangka.string' => 'Nomor rangka harus berupa teks.',

            'phone_number.required' => 'Nomor handphone wajib diisi.',
            'phone_number.string' => 'Nomor handphone harus berupa teks.',
            'phone_number.regex' => 'Format nomor handphone tidak valid.',

            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus terdiri dari 16 digit angka.',
        ];
    }
}
