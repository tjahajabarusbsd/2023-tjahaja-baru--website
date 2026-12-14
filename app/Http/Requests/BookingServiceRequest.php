<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Validation\Rule;

class BookingServiceRequest extends BaseRequest
{
    private const TIME_SLOTS = [
        '08:00', '08:30', '09:00', '09:30', '10:00',
        '10:30', '11:00', '11:30', '12:00',
    ];

    // SKY (mekanik datang ke rumah) melayani sampai jam 15:00.
    private const SKY_TIME_SLOTS = [
        '08:00', '08:30', '09:00', '09:30', '10:00',
        '10:30', '11:00', '11:30', '12:00',
        '12:30', '13:00', '13:30', '14:00', '14:30', '15:00',
    ];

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
            'jam' => [
                'required',
                Rule::in($this->input('type') === 'sky' ? self::SKY_TIME_SLOTS : self::TIME_SLOTS),
            ],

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

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $tanggal = $this->input('tanggal');
            if (!$tanggal) {
                return;
            }

            try {
                $selected = Carbon::parse($tanggal)->startOfDay();
            } catch (\Throwable $e) {
                return;
            }

            $minDate = Carbon::today()->addDays(2);
            $maxDate = Carbon::today()->addDays(7);

            if ($selected->lt($minDate) || $selected->gt($maxDate)) {
                $validator->errors()->add(
                    'tanggal',
                    'Tanggal servis hanya bisa dipilih antara 2 sampai 7 hari dari hari ini.'
                );
            }
        });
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
            'jam.in' => 'Jam servis dealer 08:00–12:00; khusus SKY 08:00–15:00 (interval 30 menit).',

            'menu_layanan.required' => 'Menu layanan wajib dipilih.',
            'menu_layanan.string' => 'Menu layanan tidak valid.',
            'menu_layanan.exists' => 'Menu layanan yang dipilih tidak tersedia.',

            'permintaan_khusus.string' => 'Permintaan khusus harus berupa teks.',
            'permintaan_khusus.max' => 'Permintaan khusus maksimal 1000 karakter.',
        ];
    }
}