<?php

namespace App\Http\Requests\Community;

use App\Models\ClubActivity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi form "Buat touring atau event" (T8).
 *
 * Aturan kondisional (rute vs event, kelipatan kuota, rekening bila
 * berbayar) diperiksa di `withValidator` supaya pesan 422-nya sesuai
 * label prototipe.
 */
class StoreActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(ClubActivity::KIND))],
            'club_id' => ['required', 'integer', 'exists:clubs,id'],
            'route_index' => ['nullable', 'integer', 'min:0'],
            'custom_route' => ['nullable', 'string', 'max:120'],
            'route_distance_km' => ['nullable', 'integer', 'min:1', 'max:3000'],
            'title' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'meet_time' => ['required', Rule::in((array) config('community.meet_times', []))],
            'quota' => ['required', 'integer', 'min:5', 'max:200'],
            'registration_mode' => ['nullable', Rule::in(array_keys(ClubActivity::REGISTRATION_MODE))],
            'fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'bank_account' => ['nullable', 'string', 'max:120'],
            'bank_holder' => ['nullable', 'string', 'max:120'],
            'fee_usage' => ['nullable', 'string', 'max:255'],
            'refund_policy' => ['nullable', Rule::in(array_keys((array) config('community.refund_policies', [])))],
            'agree_1' => ['accepted'],
            'agree_2' => ['accepted'],
            'agree_3' => ['accepted'],
            'agree_4' => ['accepted'],
            'agree_5' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'kind.required' => 'Pilih touring atau event.',
            'kind.in' => 'Jenis acara tidak dikenal.',
            'club_id.required' => 'Pilih klub penyelenggara.',
            'club_id.exists' => 'Klub tidak ditemukan.',
            'start_date.required' => 'Pilih tanggal mulai.',
            'start_date.after_or_equal' => 'Tanggal mulai tidak boleh lewat.',
            'end_date.required' => 'Pilih tanggal selesai.',
            'end_date.after_or_equal' => 'Tanggal selesai harus setelah tanggal mulai.',
            'meet_time.required' => 'Pilih jam kumpul.',
            'meet_time.in' => 'Jam kumpul tidak dikenal.',
            'quota.required' => 'Isi kuota peserta.',
            'quota.min' => 'Kuota minimal 5 peserta.',
            'quota.max' => 'Kuota maksimal 200 peserta.',
            'route_distance_km.min' => 'Jarak rute 1–3000 km.',
            'route_distance_km.max' => 'Jarak rute 1–3000 km.',
            'route_distance_km.integer' => 'Jarak rute 1–3000 km.',
            'fee.integer' => 'Nominal biaya harus angka.',
            'agree_1.accepted' => 'Centang semua pernyataan penyelenggara dulu.',
            'agree_2.accepted' => 'Centang semua pernyataan penyelenggara dulu.',
            'agree_3.accepted' => 'Centang semua pernyataan penyelenggara dulu.',
            'agree_4.accepted' => 'Centang semua pernyataan penyelenggara dulu.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $kind = (string) $this->input('kind');
            $fee = (int) $this->input('fee', 0);

            if ($kind === 'tour') {
                $custom = trim((string) $this->input('custom_route', ''));
                $routes = array_values((array) config('community.routes', []));

                if ($custom === '') {
                    $index = $this->input('route_index');

                    if ($index === null || ! isset($routes[(int) $index])) {
                        $validator->errors()->add('route_index', 'Pilih rute atau tulis rute sendiri.');
                    }
                }
            }

            if ($kind === 'event') {
                if (trim((string) $this->input('title', '')) === '') {
                    $validator->errors()->add('title', 'Tulis nama event.');
                }

                if (trim((string) $this->input('location', '')) === '') {
                    $validator->errors()->add('location', 'Tulis lokasi event.');
                }
            }

            if ((int) $this->input('quota', 0) % 5 !== 0) {
                $validator->errors()->add('quota', 'Kuota kelipatan 5.');
            }

            if ($fee > 0) {
                if (trim((string) $this->input('bank_account', '')) === ''
                    || trim((string) $this->input('bank_holder', '')) === ''
                    || trim((string) $this->input('fee_usage', '')) === '') {
                    $validator->errors()->add('bank_account', 'Lengkapi nominal dan rekening.');
                }

                if (trim((string) $this->input('refund_policy', '')) === '') {
                    $validator->errors()->add('refund_policy', 'Pilih pengembalian dana bila batal.');
                }

                if (! $this->boolean('agree_5')) {
                    $validator->errors()->add('agree_5', 'Centang pernyataan dana pendaftaran dulu.');
                }
            }
        });
    }
}
