<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pendaftaran peserta acara klub (T8).
 *
 * Dua persetujuan wajib (T&C + SIM/STNK/kontak darurat). Bukti transfer
 * opsional di sini karena kewajibannya bergantung pada biaya acara
 * (diperiksa di controller).
 */
class JoinActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxKb = (int) config('community.proof_max_kb', 4096);

        return [
            'agree_1' => ['accepted'],
            'agree_2' => ['accepted'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:' . $maxKb],
        ];
    }

    public function messages(): array
    {
        return [
            'agree_1.accepted' => 'Centang persetujuan dulu.',
            'agree_2.accepted' => 'Centang persetujuan dulu.',
            'proof.mimes' => 'Bukti transfer harus JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran bukti transfer maksimal ' . (int) round(((int) config('community.proof_max_kb', 4096)) / 1024) . ' MB.',
            'proof.file' => 'Bukti transfer tidak terbaca.',
            'proof.uploaded' => 'Bukti transfer gagal diunggah (maks. 4 MB).',
        ];
    }
}
