<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Endpoint akun harus punya rate limit: OTP hanya 4 digit sehingga
 * tanpa batas percobaan, verifikasi OTP bisa di-brute force.
 */
class UserControllerRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): UserPublic
    {
        $user = UserPublic::create([
            'name' => 'Budi Santoso',
            'phone_number' => '6281234567890',
            'password' => Hash::make('Password1!'),
        ]);

        UserPublicProfile::create([
            'user_public_id' => $user->id,
            'jenis_kelamin' => 'L',
            'tgl_lahir' => '1990-08-15',
            'total_points' => 0,
        ]);

        return $user;
    }

    public function test_verify_ganti_nomor_hp_dibatasi_setelah_10_percobaan(): void
    {
        $user = $this->makeUser();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->actingAs($user, 'user_public')
                ->postJson('/api/v1/account/verify-ganti-nomor-hp', [
                    'phone_number' => '081298765432',
                    'otp' => '9999',
                ])
                ->assertStatus(400);
        }

        $this->actingAs($user, 'user_public')
            ->postJson('/api/v1/account/verify-ganti-nomor-hp', [
                'phone_number' => '081298765432',
                'otp' => '9999',
            ])
            ->assertStatus(429);
    }

    public function test_ganti_password_dibatasi_setelah_10_percobaan(): void
    {
        $user = $this->makeUser();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->actingAs($user, 'user_public')
                ->postJson('/api/v1/account/profile/ganti-password', [
                    'old_password' => 'SalahSekali1!',
                    'new_password' => 'PasswordBaru2!',
                    'new_password_confirmation' => 'PasswordBaru2!',
                ])
                ->assertStatus(401);
        }

        $this->actingAs($user, 'user_public')
            ->postJson('/api/v1/account/profile/ganti-password', [
                'old_password' => 'SalahSekali1!',
                'new_password' => 'PasswordBaru2!',
                'new_password_confirmation' => 'PasswordBaru2!',
            ])
            ->assertStatus(429);
    }
}
