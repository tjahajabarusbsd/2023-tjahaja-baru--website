<?php

namespace App\Http\Requests;

use App\Models\Reward;
use Illuminate\Foundation\Http\FormRequest;

class RewardRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        // only allow updates if the user is logged in
        return backpack_auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [
            'merchant_id' => 'required|exists:merchants,id',
            'type' => 'required|in:' . implode(',', array_keys(Reward::TYPES)),
            'kind' => 'required|in:' . implode(',', array_keys(Reward::KINDS)),
            'title' => 'required|string|max:255',
            'max_per_user' => 'nullable|integer|min:1',
            'aktif' => 'boolean',
            'discount_type' => 'nullable|required_if:kind,' . Reward::KIND_DISKON . '|in:' . implode(',', array_keys(Reward::DISCOUNT_TYPES)),
            'discount_value' => 'nullable|required_if:kind,' . Reward::KIND_DISKON . '|integer|min:0',
            'masa_berlaku_mulai' => 'required|date',
            'masa_berlaku_selesai' => 'required|date|after_or_equal:masa_berlaku_mulai',
        ];

        if ($this->input('type') === 'public') {
            $rules = array_merge($rules, [
                'image' => 'required',
                'point' => 'required|integer|min:0',
                'quantity' => 'required|integer|min:0',
                'deskripsi' => 'required|string',
                'terms_conditions' => 'required|string',
            ]);
        }

        return $rules;
    }

    /**
     * Reward hadiah langsung tidak memakai kolom diskon. Walaupun field
     * diskon tersembunyi di form, nilainya masih ikut terkirim ke server,
     * jadi dikosongkan di sini agar tidak tersimpan.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('kind') === Reward::KIND_HADIAH) {
            $this->merge([
                'discount_type' => null,
                'discount_value' => null,
            ]);
        }
    }

    /**
     * Get the validation attributes that apply to the request.
     *
     * @return array
     */
    public function attributes()
    {
        return [
            //
        ];
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'merchant_id.required' => 'Merchant wajib diisi.',
            'title.required' => 'Nama reward wajib diisi.',
            'max_per_user.integer' => 'Batas klaim per pengguna harus berupa angka.',
            'max_per_user.min' => 'Batas klaim per pengguna minimal 1.',
            'type.required' => 'Jenis reward wajib diisi.',
            'kind.required' => 'Tipe reward wajib diisi.',
            'kind.in' => 'Tipe reward tidak valid.',
            'image.required' => 'Gambar reward wajib diunggah.',
            'point.required' => 'Total poin untuk ditukar wajib diisi.',
            'point.integer' => 'Total poin untuk ditukar harus berupa angka.',
            'quantity.required' => 'Kuantitas reward wajib diisi.',
            'quantity.integer' => 'Kuantitas reward harus berupa angka.',
            'discount_type.required_if' => 'Jenis diskon wajib diisi untuk reward diskon.',
            'discount_type.in' => 'Jenis diskon tidak valid.',
            'discount_value.required_if' => 'Nilai diskon wajib diisi untuk reward diskon.',
            'discount_value.required' => 'Nilai diskon wajib diisi.',
            'masa_berlaku_mulai.required' => 'Masa berlaku mulai wajib diisi.',
            'masa_berlaku_mulai.date' => 'Masa berlaku mulai tidak valid.',
            'masa_berlaku_selesai.required' => 'Masa berlaku selesai wajib diisi.',
            'masa_berlaku_selesai.date' => 'Masa berlaku selesai tidak valid.',
            'masa_berlaku_selesai.after_or_equal' => 'Masa berlaku selesai tidak boleh sebelum masa berlaku mulai.',
            'deskripsi.required' => 'Deskripsi reward wajib diisi.',
            'terms_conditions.required' => 'Syarat & Ketentuan reward wajib diisi.',
            'aktif.boolean' => 'Status aktif tidak valid.',
            'type.in' => 'Jenis reward tidak valid.',
        ];
    }
}
