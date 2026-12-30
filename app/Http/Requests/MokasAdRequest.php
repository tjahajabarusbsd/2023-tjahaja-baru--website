<?php

namespace App\Http\Requests;

use App\Models\MokasAd;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MokasAdRequest extends FormRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function rules()
    {
        return [
            'status' => ['required', Rule::in(array_keys(MokasAd::STATUS))],
            'mokas_listing_id' => ['nullable', 'integer', 'exists:mokas_listings,id'],
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes()
    {
        return [
            'status' => 'Status',
            'mokas_listing_id' => 'Unit di sistem penjualan',
            'catatan_admin' => 'Catatan admin',
        ];
    }

    public function messages()
    {
        return [
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status harus salah satu dari: pending, gagal, sukses.',
            'mokas_listing_id.exists' => 'Unit motor bekas yang dipilih tidak ditemukan.',
        ];
    }
}
