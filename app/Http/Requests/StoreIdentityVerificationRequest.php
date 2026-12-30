<?php

namespace App\Http\Requests;

class StoreIdentityVerificationRequest extends BaseRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $maxKb = (int) config('identity.max_kb', 5120);

        return [
            'nik' => ['required', 'digits:16'],
            'nama_ktp' => ['required', 'string', 'min:3', 'max:100'],
            'foto_ktp' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:' . $maxKb],
            'foto_selfie' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:' . $maxKb],
            'setuju_data' => ['accepted'],
        ];
    }

    public function messages()
    {
        return [
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus terdiri dari 16 digit angka.',
            'nama_ktp.required' => 'Nama sesuai KTP wajib diisi.',
            'nama_ktp.min' => 'Nama sesuai KTP minimal 3 karakter.',
            'nama_ktp.max' => 'Nama sesuai KTP maksimal 100 karakter.',
            'foto_ktp.required' => 'Foto KTP wajib diunggah.',
            'foto_ktp.image' => 'Foto KTP harus berupa gambar.',
            'foto_ktp.mimes' => 'Foto KTP harus berformat JPG, JPEG, atau PNG.',
            'foto_ktp.max' => 'Ukuran foto KTP maksimal 5 MB.',
            'foto_selfie.required' => 'Swafoto memegang KTP wajib diunggah.',
            'foto_selfie.image' => 'Swafoto harus berupa gambar.',
            'foto_selfie.mimes' => 'Swafoto harus berformat JPG, JPEG, atau PNG.',
            'foto_selfie.max' => 'Ukuran swafoto maksimal 5 MB.',
            'setuju_data.accepted' => 'Persetujuan penggunaan data wajib dicentang.',
        ];
    }
}
