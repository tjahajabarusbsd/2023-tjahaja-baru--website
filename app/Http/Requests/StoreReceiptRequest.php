<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'total_belanja' => ['required', 'integer', 'min:50000', 'max:5000000'],
            'kode_struk' => ['nullable', 'string', 'max:40'],
            'tanpa_nomor_struk' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'total_belanja.required' => 'Total belanja wajib diisi.',
            'total_belanja.integer' => 'Total belanja harus berupa angka.',
            'total_belanja.min' => 'Minimal belanja Rp50.000 untuk mendapatkan Point.',
            'total_belanja.max' => 'Maksimal total belanja Rp5.000.000 per struk.',
            'kode_struk.string' => 'Nomor struk tidak valid.',
            'kode_struk.max' => 'Nomor struk maksimal 40 karakter.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->boolean('tanpa_nomor_struk') && trim((string) $this->input('kode_struk')) === '') {
                $validator->errors()->add('kode_struk', 'Isi nomor struk.');
            }
        });
    }
}
