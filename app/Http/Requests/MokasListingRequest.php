<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MokasListingRequest extends FormRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function rules()
    {
        $id = $this->route('id');

        return [
            'external_id' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('mokas_listings', 'external_id')->ignore($id),
            ],
            'nama' => 'nullable|string|max:255',
            'brand' => 'nullable|string|max:50',
            'tahun' => 'nullable|integer|min:1950|max:2100',
            'km' => 'nullable|integer|min:0',
            'gambar' => 'nullable',
            'harga' => 'nullable|integer|min:0',
            'harga_dp' => 'nullable|integer|min:0',
            'kondisi' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string',
            'is_published' => 'nullable|boolean',
        ];
    }

    public function attributes()
    {
        return [
            'external_id' => 'ID unit (a_nomor)',
            'harga' => 'Harga jual',
            'harga_dp' => 'DP',
            'kondisi' => 'Kondisi',
        ];
    }

    public function messages()
    {
        return [
            'external_id.required' => 'ID unit wajib diisi.',
            'external_id.unique' => 'Unit dengan ID ini sudah punya baris harga.',
            'harga.integer' => 'Harga harus berupa angka tanpa titik/koma.',
            'harga_dp.integer' => 'DP harus berupa angka tanpa titik/koma.',
        ];
    }
}
