<?php

namespace App\Http\Requests;

use Carbon\Carbon;

class EditProfileRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        // Hanya user yang login yang bisa mengakses ini
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'full_name' => ['required', 'max:50', 'regex:/^(?=.*\p{L})[\p{L}\s.\'-]+$/u'],
            'gender' => ['nullable', 'in:L,P'],
            'birth_date' => [
                'nullable',
                'date_format:d/m/Y',
                // Profil juga dijaga 18+: sama dengan aturan pendaftaran.
                'before_or_equal:' . Carbon::now()->subYears(18)->format('d/m/Y'),
            ],
            'photo_filename' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            // 'email' => ['required', 'email', 'max:255', 'unique:user_publics,email,' . $userId],
            // 'phone' => ['required', 'string', 'regex:/^(\+62|62|0)8[1-9][0-9]{7,10}$/', 'unique:user_publics,phone_number,' . $userId],
        ];
    }

    public function messages()
    {
        return [
            'full_name.required' => 'Nama wajib diisi.',
            'full_name.max' => 'Nama maksimal :max karakter.',
            'full_name.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, tanda petik, dan tanda hubung.',
            'gender.in' => 'Jenis kelamin harus L (Laki-laki) atau P (Perempuan).',
            'birth_date.date_format' => 'Format tanggal lahir harus dd/mm/yyyy.',
            'birth_date.before_or_equal' => 'Anda harus berusia minimal 18 tahun.',
            'photo_filename.image' => 'File yang diupload harus berupa gambar.',
            'photo_filename.mimes' => 'Format gambar yang diizinkan adalah jpg, jpeg, atau png.',
            'photo_filename.max' => 'Ukuran gambar maksimal adalah 2MB.',
            // 'email.required' => 'Email wajib diisi.',
            // 'email.email' => 'Format email tidak valid.',
            // 'email.unique' => 'Email sudah digunakan.',
            // 'phone.required' => 'Nomor handphone wajib diisi.',
            // 'phone.string' => 'Nomor handphone harus berupa teks',
            // 'phone.regex' => 'Format nomor handphone tidak valid',
            // 'phone.unique' => 'Nomor handphone sudah digunakan.',
        ];
    }
}
