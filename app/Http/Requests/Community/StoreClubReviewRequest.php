<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;

class StoreClubReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'club_activity_id' => ['required', 'integer', 'min:1'],
            'rating_overall' => ['required', 'integer', 'between:1,5'],
            'rating_org' => ['nullable', 'integer', 'between:1,5'],
            'rating_safety' => ['nullable', 'integer', 'between:1,5'],
            'rating_cost' => ['nullable', 'integer', 'between:1,5'],
            'rating_punctuality' => ['nullable', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'club_activity_id.required' => 'Pilih acara yang diulas.',
            'rating_overall.required' => 'Pilih bintang penilaian keseluruhan dulu.',
            'rating_overall.between' => 'Penilaian keseluruhan harus 1 sampai 5 bintang.',
            'rating_org.between' => 'Penilaian koordinasi harus 1 sampai 5 bintang.',
            'rating_safety.between' => 'Penilaian keselamatan harus 1 sampai 5 bintang.',
            'rating_cost.between' => 'Penilaian transparansi biaya harus 1 sampai 5 bintang.',
            'rating_punctuality.between' => 'Penilaian ketepatan waktu harus 1 sampai 5 bintang.',
            'body.max' => 'Ulasan maksimal 1.000 karakter.',
        ];
    }
}
