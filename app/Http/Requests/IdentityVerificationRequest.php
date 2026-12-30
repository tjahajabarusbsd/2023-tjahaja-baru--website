<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IdentityVerificationRequest extends FormRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function rules()
    {
        return [
            'status' => ['required', Rule::in(['verified', 'rejected'])],
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->input('status') === 'rejected' && trim((string) $this->input('catatan_admin')) === '') {
                $validator->errors()->add('catatan_admin', 'Catatan penolakan wajib diisi bila status Ditolak.');
            }
        });
    }

    public function attributes()
    {
        return [
            'status' => 'Status verifikasi',
            'catatan_admin' => 'Catatan admin',
        ];
    }

    public function messages()
    {
        return [
            'status.required' => 'Status verifikasi wajib dipilih.',
            'status.in' => 'Status harus Terverifikasi atau Ditolak.',
        ];
    }
}
