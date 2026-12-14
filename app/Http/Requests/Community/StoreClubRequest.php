<?php

namespace App\Http\Requests\Community;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

/**
 * Pendaftaran klub baru (form "Daftarkan klub baru" di Draft).
 *
 * Tidak ada unggahan di form ini (KTP menyusul dan opsional), jadi request
 * dikirim sebagai JSON. Semua pernyataan pengurus wajib dicentang — server
 * memeriksanya ulang, bukan hanya tombol di klien.
 */
class StoreClubRequest extends BaseRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:80'],
            'focus' => ['required', Rule::in(array_keys((array) config('community.focus', [])))],
            'membership_mode' => ['required', Rule::in(['open', 'approval'])],
            'fee_monthly' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'bank_account' => ['nullable', 'string', 'max:120'],

            'secretary_name' => ['nullable', 'string', 'max:120', 'required_with:secretary_phone'],
            'secretary_phone' => ['nullable', 'string', 'max:20', 'required_with:secretary_name',
                'regex:/^(\+62|62|0)8[1-9][0-9]{7,10}$/'],
            'treasurer_name' => ['nullable', 'string', 'max:120', 'required_with:treasurer_phone'],
            'treasurer_phone' => ['nullable', 'string', 'max:20', 'required_with:treasurer_name',
                'regex:/^(\+62|62|0)8[1-9][0-9]{7,10}$/'],

            'agree_1' => ['accepted'],
            'agree_2' => ['accepted'],
            'agree_3' => ['accepted'],
            'agree_4' => ['accepted'],
            'agree_5' => ['accepted'],
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama klub wajib diisi.',
            'name.max' => 'Nama klub maksimal 120 karakter.',
            'city.required' => 'Kota basis wajib diisi.',
            'focus.in' => 'Fokus motor tidak dikenal.',
            'membership_mode.in' => 'Mode keanggotaan tidak dikenal.',
            'fee_monthly.integer' => 'Iuran harus berupa angka.',
            'fee_monthly.min' => 'Iuran tidak boleh negatif.',
            'bank_account.max' => 'Rekening maksimal 120 karakter.',

            'secretary_name.required_with' => 'Nama sekretaris wajib diisi bila nomornya diisi.',
            'secretary_phone.required_with' => 'Nomor HP sekretaris wajib diisi bila namanya diisi.',
            'secretary_phone.regex' => 'Format nomor HP sekretaris tidak valid.',
            'treasurer_name.required_with' => 'Nama bendahara wajib diisi bila nomornya diisi.',
            'treasurer_phone.required_with' => 'Nomor HP bendahara wajib diisi bila namanya diisi.',
            'treasurer_phone.regex' => 'Format nomor HP bendahara tidak valid.',

            'agree_1.accepted' => 'Centang semua pernyataan pengurus dulu.',
            'agree_2.accepted' => 'Centang semua pernyataan pengurus dulu.',
            'agree_3.accepted' => 'Centang semua pernyataan pengurus dulu.',
            'agree_4.accepted' => 'Centang semua pernyataan pengurus dulu.',
            'agree_5.accepted' => 'Centang semua pernyataan pengurus dulu.',
        ];
    }
}
