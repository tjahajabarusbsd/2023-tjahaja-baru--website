<?php

namespace App\Http\Requests;

class StoreBprCreditApplicationRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1000000', 'max:25000000'],
            'tenor' => ['required', 'integer', 'min:3', 'max:36'],
            'collateral_type' => ['required', 'in:motor,mobil'],
            'agree' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Jumlah pinjaman wajib diisi.',
            'amount.min' => 'Jumlah pinjaman minimal Rp 1.000.000.',
            'amount.max' => 'Jumlah pinjaman maksimal Rp 25.000.000.',
            'tenor.required' => 'Tenor wajib dipilih.',
            'tenor.min' => 'Tenor minimal 3 bulan.',
            'tenor.max' => 'Tenor maksimal 36 bulan.',
            'collateral_type.required' => 'Jenis jaminan wajib dipilih.',
            'collateral_type.in' => 'Jenis jaminan tidak valid.',
            'agree.accepted' => 'Persetujuan pengiriman data wajib dicentang.',
        ];
    }
}
