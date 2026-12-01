<?php

namespace App\Http\Requests;

class BookingServiceRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'type' => 'nullable|in:dealer,sky',
            'motor_id' => 'required|exists:nomor_rangkas,id',
            'dealer_id' => 'nullable|required_if:type,dealer|integer',
            'tanggal' => 'required|date',
            'menu_layanan' => 'required|exists:master_menu_layanan,code',
            'permintaan_khusus' => 'nullable|string|max:1000',
            'jam' => 'required',

            // Khusus SKY: mekanik datang ke alamat konsumen.
            'address' => 'nullable|required_if:type,sky|string|max:500',
            'address_note' => 'nullable|required_if:type,sky|string|max:200',
            'location_lat' => 'nullable|required_if:type,sky|numeric|between:-90,90',
            'location_lng' => 'nullable|required_if:type,sky|numeric|between:-180,180',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (!$this->filled('type')) {
            $this->merge(['type' => 'dealer']);
        }
    }

    public function messages()
    {
        return [
            'motor_id.required' => 'Motor wajib dipilih.',
            'motor_id.exists' => 'Motor yang dipilih tidak ditemukan atau tidak terdaftar.',
            'dealer_id.required' => 'Dealer wajib dipilih.',
            'dealer_id.integer' => 'ID Dealer harus berupa angka.',
            'address.required_if' => 'Alamat lengkap wajib diisi untuk SKY.',
            'address_note.required_if' => 'Patokan rumah wajib diisi untuk SKY.',
            'location_lat.required_if' => 'Lokasi wajib dibagikan untuk SKY.',
            'location_lng.required_if' => 'Lokasi wajib dibagikan untuk SKY.',
            'tanggal.required' => 'Tanggal wajib diisi.',
            'tanggal.date' => 'Format tanggal tidak valid. Gunakan format YYYY-MM-DD.',
            'jam.required' => 'Jam servis wajib diisi.',

            'menu_layanan.required' => 'Menu layanan wajib dipilih.',
            'menu_layanan.string' => 'Menu layanan tidak valid.',
            'menu_layanan.exists' => 'Menu layanan yang dipilih tidak tersedia.',

            'permintaan_khusus.string' => 'Permintaan khusus harus berupa teks.',
            'permintaan_khusus.max' => 'Permintaan khusus maksimal 1000 karakter.',
        ];
    }
}