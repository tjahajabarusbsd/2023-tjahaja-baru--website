<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubMember;
use App\Models\UserPublic;
use App\Services\PhoneNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran klub baru.
 *
 * Klub baru selalu `pending` dan baru tampil publik setelah super admin
 * memverifikasinya (T6). Calon pengurus disimpan di `clubs.proposed_officers`:
 * nomor HP dicocokkan ke akun Theta, dan yang belum punya akun tetap
 * tersimpan (`user_public_id` null) tanpa memblokir pendaftaran.
 */
class ClubRegistrationService
{
    private const MAX_OFFICERS = 3;

    public function register(UserPublic $user, array $data): Club
    {
        $this->guardSingleLeadership($user);
        $this->guardUniqueName($data['name']);

        $fee = (int) ($data['fee_monthly'] ?? 0);
        $bankAccount = trim((string) ($data['bank_account'] ?? ''));

        if ($fee > 0 && $bankAccount === '') {
            throw ValidationException::withMessages([
                'bank_account' => 'Isi rekening klub untuk iuran bulanan.',
            ]);
        }

        $officers = $this->buildOfficers($user, $data);

        return DB::transaction(function () use ($user, $data, $fee, $bankAccount, $officers) {
            return Club::create([
                'name' => trim($data['name']),
                'city' => trim($data['city']),
                'focus' => $data['focus'],
                // Klub beriuran selalu memakai persetujuan admin.
                'membership_mode' => $fee > 0 ? 'approval' : $data['membership_mode'],
                'fee_monthly' => $fee,
                'bank_account' => $bankAccount !== '' ? $bankAccount : null,
                'status' => 'pending',
                'proposed_officers' => $officers,
                'created_by' => $user->id,
            ]);
        });
    }

    /** Satu pengguna hanya boleh menjadi ketua pada satu klub aktif. */
    private function guardSingleLeadership(UserPublic $user): void
    {
        $existing = Club::query()
            ->where('created_by', $user->id)
            ->whereIn('status', ['pending', 'verified'])
            ->first();

        if ($existing) {
            throw ValidationException::withMessages([
                'name' => 'Kamu masih tercatat sebagai ketua ' . $existing->name . '.',
            ]);
        }
    }

    private function guardUniqueName(string $name): void
    {
        $exists = Club::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => 'Nama klub sudah dipakai.',
            ]);
        }
    }

    /**
     * Ketua = pendaftar. Sekretaris/bendahara opsional; nomor HP dinormalisasi
     * dan ditautkan ke akun bila sudah terdaftar.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildOfficers(UserPublic $user, array $data): array
    {
        $officers = [[
            'role' => 'ketua',
            'name' => $user->name,
            'phone' => $user->phone_number,
            'user_public_id' => $user->id,
        ]];

        $phones = [$user->phone_number => 'ketua'];

        // Nama field di request berbahasa Inggris (secretary_/treasurer_),
        // peran yang disimpan tetap istilah Indonesia.
        foreach (['sekretaris' => 'secretary', 'bendahara' => 'treasurer'] as $role => $field) {
            $name = trim((string) ($data[$field . '_name'] ?? ''));
            $phone = trim((string) ($data[$field . '_phone'] ?? ''));

            if ($name === '' || $phone === '') {
                continue;
            }

            $normalized = PhoneNumberService::normalize($phone);

            if (isset($phones[$normalized])) {
                $other = $phones[$normalized];

                throw ValidationException::withMessages([
                    $field . '_phone' => $other === 'ketua'
                        ? 'Nomor HP ' . $role . ' tidak boleh sama dengan nomormu.'
                        : 'Nomor HP sekretaris dan bendahara harus berbeda.',
                ]);
            }

            $phones[$normalized] = $role;

            $officers[] = [
                'role' => $role,
                'name' => $name,
                'phone' => $normalized,
                'user_public_id' => UserPublic::where('phone_number', $normalized)->value('id'),
            ];
        }

        return array_slice($officers, 0, self::MAX_OFFICERS);
    }
}
