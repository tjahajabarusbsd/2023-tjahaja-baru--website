<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\UserPublic;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Response setelah profil diperbarui (POST /account/profile/edit).
 *
 * @mixin UserPublic
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $profile = $this->profile;

        return [
            'full_name' => (string) $this->name,
            'gender' => (string) $profile->jenis_kelamin,
            'birth_date' => $profile->tgl_lahir
                ? Carbon::parse($profile->tgl_lahir)->format('d/m/Y')
                : null,
            'photo_filename' => (string) $profile->foto_profil,
        ];
    }
}
