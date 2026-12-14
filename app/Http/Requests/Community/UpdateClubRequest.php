<?php

namespace App\Http\Requests\Community;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

/**
 * Ubah pengajuan klub yang masih `pending` (T7.1).
 *
 * Sama seperti form pendaftaran, tetapi pernyataan pengurus tidak diulang —
 * persetujuan awal tetap tercatat pada baris klub.
 */
class UpdateClubRequest extends BaseRequest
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
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama klub wajib diisi.',
            'city.required' => 'Kota basis wajib diisi.',
            'focus.in' => 'Fokus motor tidak dikenal.',
            'membership_mode.in' => 'Mode keanggotaan tidak dikenal.',
            'fee_monthly.min' => 'Iuran tidak boleh negatif.',
            'secretary_name.required_with' => 'Nama sekretaris wajib diisi bila nomornya diisi.',
            'secretary_phone.required_with' => 'Nomor HP sekretaris wajib diisi bila namanya diisi.',
            'secretary_phone.regex' => 'Format nomor HP sekretaris tidak valid.',
            'treasurer_name.required_with' => 'Nama bendahara wajib diisi bila nomornya diisi.',
            'treasurer_phone.required_with' => 'Nomor HP bendahara wajib diisi bila namanya diisi.',
            'treasurer_phone.regex' => 'Format nomor HP bendahara tidak valid.',
        ];
    }
}
