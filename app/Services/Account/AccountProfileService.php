<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Penanganan perubahan data profil user publik.
 */
final class AccountProfileService
{
    /**
     * Perbarui nama user beserta data profilnya dalam satu transaksi.
     *
     * @param array<string, mixed> $data hasil validated() dari EditProfileRequest
     */
    public function update(UserPublic $user, array $data, ?UploadedFile $photo = null): UserPublicProfile
    {
        $profile = DB::transaction(function () use ($user, $data, $photo): UserPublicProfile {
            $user->update([
                'name' => $data['full_name'],
            ]);

            $profile = $user->profile;

            if (!empty($data['gender'])) {
                $profile->jenis_kelamin = $data['gender'];
            }

            if (!empty($data['birth_date'])) {
                $profile->tgl_lahir = Carbon::createFromFormat('d/m/Y', $data['birth_date'])
                    ->format('Y-m-d');
            }

            if ($photo !== null) {
                // Disimpan sebagai data URL; mutator setFotoProfilAttribute()
                // di model yang mengurus penyimpanan file fisiknya.
                $profile->foto_profil = 'data:' . $photo->getMimeType()
                    . ';base64,' . base64_encode((string) file_get_contents($photo->getPathname()));
            }

            $profile->save();

            return $profile;
        });

        try {
            app(ProfileCompletionPointService::class)->awardIfEligible($user);
        } catch (\Throwable $e) {
            Log::warning('Gagal memberi Point lengkapi profil user_id=' . $user->id . ': ' . $e->getMessage());
        }

        return $profile;
    }
}
