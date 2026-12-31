<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdminChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(array_keys(\App\Models\ClubAdminChangeRequest::ACTION))],
            'role' => ['required', Rule::in(array_keys(\App\Models\ClubAdminChangeRequest::ROLE))],
            'new_name' => ['required_if:action,add,replace', 'nullable', 'string', 'max:120'],
            'new_phone' => ['required_if:action,add,replace', 'nullable', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:1000'],
            'agree' => ['accepted'],
            'berita_acara' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'action.required' => 'Pilih jenis perubahan.',
            'action.in' => 'Jenis perubahan tidak dikenal.',
            'role.required' => 'Pilih jabatan.',
            'role.in' => 'Jabatan tidak dikenal.',
            'new_name.required_if' => 'Nama admin baru wajib diisi.',
            'new_phone.required_if' => 'Nomor HP akun Theta admin baru wajib diisi.',
            'reason.required' => 'Alasan perubahan wajib diisi.',
            'reason.max' => 'Alasan perubahan maksimal 1.000 karakter.',
            'agree.accepted' => 'Centang persetujuan pengurus dulu.',
            'berita_acara.mimes' => 'Berita acara harus PDF, JPG, atau PNG.',
            'berita_acara.max' => 'Ukuran berita acara maksimal 2 MB.',
        ];
    }
}
