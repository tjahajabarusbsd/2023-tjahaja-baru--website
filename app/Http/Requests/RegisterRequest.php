<?php

namespace App\Http\Requests;

use Carbon\Carbon;

class RegisterRequest extends BaseRequest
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
            'name' => ['required', 'max:50', 'regex:/^(?=.*\p{L})[\p{L}\s.\'-]+$/u'],
            'birth_date' => [
                'required',
                'date_format:d/m/Y',
                // Batas umur: hanya 18 tahun ke atas yang boleh mendaftar.
                'before_or_equal:' . Carbon::now()->subYears(18)->format('d/m/Y'),
            ],
            'phone_number' => [
                'required',
                'string',
                'regex:/^(\+62|62|0)8[1-9][0-9]{7,10}$/',
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => 'required|string|min:8',
            'referral_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama wajib diisi',
            'name.string' => 'Nama harus berupa teks',
            'name.max' => 'Nama tidak boleh lebih dari :max karakter',
            'name.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, tanda petik, dan tanda hubung',
            'birth_date.required' => 'Tanggal lahir wajib diisi',
            'birth_date.date_format' => 'Format tanggal lahir harus dd/mm/yyyy',
            'birth_date.before_or_equal' => 'Anda harus berusia minimal 18 tahun untuk mendaftar',
            'phone_number.required' => 'Nomor handphone wajib diisi',
            'phone_number.string' => 'Nomor handphone harus berupa teks',
            'phone_number.regex' => 'Format nomor handphone tidak valid',
            'password.required' => 'Password wajib diisi',
            'password.string' => 'Password harus berupa teks',
            'password.min' => 'Password minimal harus :min karakter',
            'password.confirmed' => 'Konfirmasi password tidak cocok',
            'referral_code.max' => 'Kode referral maksimal 20 karakter',
        ];
    }
}
