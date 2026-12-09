<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApparelRequest extends FormRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function rules()
    {
        return [
            'apparel_category_id' => 'nullable|integer|exists:apparel_categories,id',
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable',
            'is_active' => 'nullable|boolean',
        ];
    }

    public function attributes()
    {
        return [
            'apparel_category_id' => 'Kategori apparel',
            'name' => 'Nama apparel',
            'price' => 'Harga',
            'stock' => 'Stok',
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama apparel tidak boleh kosong.',
            'price.required' => 'Harga tidak boleh kosong.',
            'price.numeric' => 'Harga harus berupa angka.',
            'stock.required' => 'Stok tidak boleh kosong.',
            'stock.integer' => 'Stok harus berupa angka bulat.',
        ];
    }
}
