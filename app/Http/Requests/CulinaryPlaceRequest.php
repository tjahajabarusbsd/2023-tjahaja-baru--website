<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CulinaryPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return backpack_auth()->check();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', Rule::in(array_keys(config('culinary.types', [])))],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'address' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:80'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'phone' => ['nullable', 'string', 'max:30'],
            'price_level' => ['nullable', 'integer', 'between:1,3'],
            'is_active' => ['boolean'],
            'is_verified' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama tempat',
            'type' => 'jenis tempat',
            'merchant_id' => 'merchant grup',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
        ];
    }
}
