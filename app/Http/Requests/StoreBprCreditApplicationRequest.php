<?php

namespace App\Http\Requests;

class StoreBprCreditApplicationRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1000000', 'max:25000000'],
            'tenor' => ['required', 'integer', 'min:3', 'max:36'],
            'collateral_type' => ['required', 'in:motor,mobil'],
            'dokumen' => ['required', 'array'],
            'dokumen.bpkb' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'dokumen.stnk' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'dokumen.nota_pajak' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'dokumen.ktp' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'dokumen.kk' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'agree' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Jumlah pinjaman wajib diisi.',
            'amount.min' => 'Jumlah pinjaman minimal Rp 1.000.000.',
            'amount.max' => 'Jumlah pinjaman maksimal Rp 25.000.000.',
            'tenor.required' => 'Tenor wajib dipilih.',
            'tenor.min' => 'Tenor minimal 3 bulan.',
            'tenor.max' => 'Tenor maksimal 36 bulan.',
            'collateral_type.required' => 'Jenis jaminan wajib dipilih.',
            'collateral_type.in' => 'Jenis jaminan tidak valid.',
            'agree.accepted' => 'Persetujuan pengiriman data wajib dicentang.',
            'dokumen.required' => 'Lengkapi semua dokumen pengajuan terlebih dahulu.',
            'dokumen.bpkb.required' => 'Foto BPKB wajib diunggah.',
            'dokumen.bpkb.image' => 'Foto BPKB harus berupa gambar.',
            'dokumen.bpkb.mimes' => 'Foto BPKB harus JPG, JPEG, atau PNG.',
            'dokumen.bpkb.max' => 'Ukuran foto BPKB maksimal 5 MB.',
            'dokumen.stnk.required' => 'Foto STNK wajib diunggah.',
            'dokumen.stnk.image' => 'Foto STNK harus berupa gambar.',
            'dokumen.stnk.mimes' => 'Foto STNK harus JPG, JPEG, atau PNG.',
            'dokumen.stnk.max' => 'Ukuran foto STNK maksimal 5 MB.',
            'dokumen.nota_pajak.required' => 'Nota pajak wajib diunggah.',
            'dokumen.nota_pajak.image' => 'Nota pajak harus berupa gambar.',
            'dokumen.nota_pajak.mimes' => 'Nota pajak harus JPG, JPEG, atau PNG.',
            'dokumen.nota_pajak.max' => 'Ukuran nota pajak maksimal 5 MB.',
            'dokumen.ktp.required' => 'Foto KTP wajib diunggah.',
            'dokumen.ktp.image' => 'Foto KTP harus berupa gambar.',
            'dokumen.ktp.mimes' => 'Foto KTP harus JPG, JPEG, atau PNG.',
            'dokumen.ktp.max' => 'Ukuran foto KTP maksimal 5 MB.',
            'dokumen.kk.required' => 'Foto Kartu Keluarga wajib diunggah.',
            'dokumen.kk.image' => 'Foto Kartu Keluarga harus berupa gambar.',
            'dokumen.kk.mimes' => 'Foto Kartu Keluarga harus JPG, JPEG, atau PNG.',
            'dokumen.kk.max' => 'Ukuran foto Kartu Keluarga maksimal 5 MB.',
        ];
    }
}
