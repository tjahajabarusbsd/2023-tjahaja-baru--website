<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class DeleteAccountRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
            'confirm' => ['required', 'string', Rule::in(['HAPUS'])],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Password wajib diisi untuk menonaktifkan akun.',
            'confirm.required' => 'Ketik HAPUS untuk mengonfirmasi.',
            'confirm.in' => 'Ketik HAPUS untuk mengonfirmasi.',
        ];
    }
}
