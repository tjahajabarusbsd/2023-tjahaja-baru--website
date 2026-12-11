<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CulinaryMenuItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return backpack_auth()->check();
    }

    public function rules(): array
    {
        return [
            'place_id' => ['required', 'integer', 'exists:culinary_places,id'],
            'name' => ['required', 'string', 'max:150'],
            'price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price_verified_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
            'is_verified' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'place_id' => 'tempat',
            'name' => 'nama menu',
            'price' => 'harga',
            'price_verified_at' => 'tanggal verifikasi harga',
        ];
    }
}
