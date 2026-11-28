<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\UserPublic;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data akun untuk endpoint GET /account/profile.
 *
 * @mixin UserPublic
 */
class AccountResource extends JsonResource
{
    /**
     * @param array<string, mixed> $membership hasil LoyaltyService::getTierByPoints()
     */
    public function __construct(UserPublic $resource, private readonly array $membership)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $profile = $this->profile;

        return [
            'user_id' => (int) $this->id,
            'name' => (string) $this->name,
            'email' => (string) $this->email,
            'no_handphone' => $this->localPhoneNumber(),
            'jenis_kelamin' => $profile->jenis_kelamin ?? '',
            'tanggal_lahir' => $profile->tgl_lahir ?? '',
            // Catatan: asset(null) mengembalikan base URL, bukan string kosong.
            // Perilaku ini dipertahankan agar kontrak dengan app mobile tidak
            // berubah; lihat catatan refactor.
            'foto_profil' => asset($profile->foto_profil) ?? '',
            'membership' => $this->membership,
        ];
    }

    /**
     * Konversi nomor tersimpan (62...) ke format tampilan lokal (0...).
     */
    private function localPhoneNumber(): string
    {
        $phoneNumber = (string) $this->phone_number;

        if (substr($phoneNumber, 0, 2) === '62') {
            return '0' . substr($phoneNumber, 2);
        }

        return $phoneNumber;
    }
}
