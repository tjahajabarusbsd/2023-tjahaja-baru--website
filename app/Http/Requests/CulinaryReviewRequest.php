<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CulinaryReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return backpack_auth()->check();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'reject_reason' => ['nullable', 'string', 'max:255', 'required_if:status,rejected'],
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => 'status ulasan',
            'reject_reason' => 'alasan penolakan',
        ];
    }

    public function messages(): array
    {
        return [
            'reject_reason.required_if' => 'Isi alasan penolakan agar pengguna tahu kesalahannya.',
        ];
    }
}
