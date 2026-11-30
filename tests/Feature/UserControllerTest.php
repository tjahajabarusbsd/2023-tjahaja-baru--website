<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PhoneChangeRequest;
use App\Models\PointTransaction;
use App\Models\UserIdentity;
use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use App\Services\WhatsAppService;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Characterization test untuk App\Http\Controllers\Api\v1\UserController.
 *
 * Test ini mengunci perilaku endpoint akun SEBELUM refactor: status code,
 * pesan error, bentuk response, dan efek samping ke database. Semua test
 * harus hijau baik sebelum maupun sesudah refactor.
 */
class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1';

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function makeUser(string $phone = '6281234567890'): UserPublic
    {
        return UserPublic::create([
            'name' => 'Budi Santoso',
            'phone_number' => $phone,
            'email' => null,
            'password' => Hash::make('Password1!'),
        ]);
    }

    private function makeProfile(UserPublic $user, int $points = 0, int $lifetime = 0): UserPublicProfile
    {
        $profile = new UserPublicProfile();
        // lifetime_points sengaja tidak ada di $fillable model, jadi di-set
        // lewat forceFill agar data test bisa menguji tier membership.
        $profile->forceFill([
            'user_public_id' => $user->id,
            'jenis_kelamin' => 'L',
            'tgl_lahir' => '1990-08-15',
            'total_points' => $points,
            'lifetime_points' => $lifetime,
        ]);

        $profile->save();

        return $profile;
    }

    private function fakeWhatsApp(): void
    {
        $this->mock(WhatsAppService::class, function ($mock): void {
            $mock->shouldReceive('send')
                ->once()
                ->andReturn(new Response(new Psr7Response(
                    200,
                    [],
                    (string) json_encode(['status' => 'success'])
                )));
        });
    }

    // ---------------------------------------------------------------
    // Autentikasi
    // ---------------------------------------------------------------

    public function test_endpoint_menolak_tamu(): void
    {
        $this->getJson(self::BASE . '/user')->assertStatus(401);
    }

    // ---------------------------------------------------------------
    // GET /user
    // ---------------------------------------------------------------

    public function test_get_user_mengembalikan_identitas_dan_poin(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user, 120, 4000);

        $response = $this->actingAs($user, 'user_public')
            ->getJson(self::BASE . '/user');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', (string) $user->id)
            ->assertJsonPath('data.name', 'Budi Santoso')
            ->assertJsonPath('data.points', 120)
            ->assertJsonPath('data.life_time_points', 4000);
    }

    // ---------------------------------------------------------------
    // GET /account/profile
    // ---------------------------------------------------------------

    public function test_get_account_menormalkan_nomor_hp_dan_mengembalikan_membership(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user, 0, 0);

        $response = $this->actingAs($user, 'user_public')
            ->getJson(self::BASE . '/account/profile');

        $response->assertStatus(200)
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.name', 'Budi Santoso')
            ->assertJsonPath('data.no_handphone', '081234567890')
            ->assertJsonPath('data.jenis_kelamin', 'L')
            // PR #72: tier terendah berganti nama Basic -> Bronze.
            ->assertJsonPath('data.membership.tier', 'Bronze')
            ->assertJsonPath('data.membership.slug', 'bronze');
    }

    public function test_get_account_membership_dihitung_dari_poin_12_bulan_terakhir(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user, 10, 1500);

        // PR #72: level dihitung dari PointTransaction 12 bulan terakhir,
        // bukan dari lifetime_points di profil (yang di sini cuma 1500).
        // Ambang Silver sekarang 2000 (Bronze 0-1999).
        PointTransaction::create([
            'user_public_id' => $user->id,
            'type' => 'earn',
            'status' => 'active',
            'points' => 2500,
            'rule_key' => 'qr_scan',
            'idempotency_key' => 'test-silver-1',
        ]);

        $this->actingAs($user, 'user_public')
            ->getJson(self::BASE . '/account/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.membership.tier', 'Silver')
            ->assertJsonPath('data.membership.slug', 'silver');
    }

    public function test_get_account_poin_lebih_dari_12_bulan_tidak_menaikkan_level(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user, 10, 5000);

        // created_at tidak ada di $fillable, jadi di-set via forceFill agar
        // transaksi benar-benar berada di luar jendela 12 bulan.
        $oldTransaction = PointTransaction::create([
            'user_public_id' => $user->id,
            'type' => 'earn',
            'status' => 'active',
            'points' => 5000,
            'rule_key' => 'qr_scan',
            'idempotency_key' => 'test-old-points-1',
        ]);

        $oldTransaction->forceFill([
            'created_at' => now()->subMonths(13),
            'updated_at' => now()->subMonths(13),
        ])->save();

        $this->actingAs($user, 'user_public')
            ->getJson(self::BASE . '/account/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.membership.tier', 'Bronze');
    }

    // ---------------------------------------------------------------
    // POST /account/profile/edit
    // ---------------------------------------------------------------

    public function test_edit_profile_memperbarui_nama_gender_dan_tanggal_lahir(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $response = $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/edit', [
                'full_name' => 'Budi Setiawan',
                'gender' => 'P',
                'birth_date' => '17/08/1995',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.full_name', 'Budi Setiawan')
            ->assertJsonPath('data.gender', 'P')
            ->assertJsonPath('data.birth_date', '17/08/1995');

        $this->assertDatabaseHas('user_publics', [
            'id' => $user->id,
            'name' => 'Budi Setiawan',
        ]);

        $this->assertDatabaseHas('user_public_profiles', [
            'user_public_id' => $user->id,
            'jenis_kelamin' => 'P',
            'tgl_lahir' => '1995-08-17',
        ]);
    }

    public function test_edit_profile_menolak_nama_kosong(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/edit', [])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Nama wajib diisi.');
    }

    public function test_edit_profile_menolak_format_tanggal_salah(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/edit', [
                'full_name' => 'Budi',
                'birth_date' => '1995-08-17',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    // ---------------------------------------------------------------
    // POST /account/profile/ganti-password
    // ---------------------------------------------------------------

    public function test_ganti_password_berhasil(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/ganti-password', [
                'old_password' => 'Password1!',
                'new_password' => 'PasswordBaru2!',
                'new_password_confirmation' => 'PasswordBaru2!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertTrue(Hash::check('PasswordBaru2!', $user->fresh()->password));
    }

    public function test_ganti_password_menolak_password_lama_salah(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/ganti-password', [
                'old_password' => 'SalahSekali1!',
                'new_password' => 'PasswordBaru2!',
                'new_password_confirmation' => 'PasswordBaru2!',
            ])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Password lama yang Anda masukkan tidak cocok. Silakan periksa kembali.');

        $this->assertTrue(Hash::check('Password1!', $user->fresh()->password));
    }

    public function test_ganti_password_menolak_konfirmasi_tidak_cocok(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/ganti-password', [
                'old_password' => 'Password1!',
                'new_password' => 'PasswordBaru2!',
                'new_password_confirmation' => 'Beda3!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Konfirmasi password tidak cocok.');
    }

    public function test_ganti_password_menolak_password_lemah(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/profile/ganti-password', [
                'old_password' => 'Password1!',
                'new_password' => 'abc',
                'new_password_confirmation' => 'abc',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    // ---------------------------------------------------------------
    // POST /account/request-ganti-nomor-hp
    // ---------------------------------------------------------------

    public function test_request_ganti_nomor_hp_mengirim_otp_dan_membuat_request(): void
    {
        $this->fakeWhatsApp();

        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/request-ganti-nomor-hp', [
                'new_phone_number' => '081298765432',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.new_phone_number', '6281298765432');

        $this->assertDatabaseHas('phone_change_requests', [
            'user_public_id' => $user->id,
            'new_phone_number' => '6281298765432',
            'status' => 'pending',
        ]);

        $this->assertNotNull(PhoneChangeRequest::where('user_public_id', $user->id)->value('otp'));
    }

    public function test_request_ganti_nomor_hp_menolak_nomor_sama(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/request-ganti-nomor-hp', [
                'new_phone_number' => '081234567890',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Nomor HP baru sama dengan nomor saat ini');
    }

    public function test_request_ganti_nomor_hp_menolak_nomor_sudah_dipakai(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);

        $other = $this->makeUser('6281111111111');
        $this->makeProfile($other);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/request-ganti-nomor-hp', [
                'new_phone_number' => '081111111111',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Nomor HP baru sudah digunakan.');
    }

    public function test_request_ganti_nomor_hp_menolak_format_tidak_valid(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/request-ganti-nomor-hp', [
                'new_phone_number' => '12345',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Format nomor HP tidak valid');
    }

    // ---------------------------------------------------------------
    // POST /account/verify-ganti-nomor-hp
    // ---------------------------------------------------------------

    private function makeChangeRequest(UserPublic $user, string $otp = '1234', ?string $expiresAt = '+5 minutes'): PhoneChangeRequest
    {
        return PhoneChangeRequest::create([
            'user_public_id' => $user->id,
            'new_phone_number' => '6281298765432',
            'otp' => Hash::make($otp),
            'otp_expires_at' => $expiresAt === null ? null : now()->modify($expiresAt),
            'last_otp_sent_at' => now(),
            'status' => 'pending',
        ]);
    }

    public function test_verify_ganti_nomor_hp_berhasil_mengganti_nomor_dan_identity(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);

        UserIdentity::create([
            'user_public_id' => $user->id,
            'provider' => 'phone',
            'provider_id' => '6281234567890',
        ]);

        $request = $this->makeChangeRequest($user, '1234');

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/verify-ganti-nomor-hp', [
                'phone_number' => '081298765432',
                'otp' => '1234',
            ])
            ->assertStatus(200)
            ->assertJsonPath('message', 'Nomor HP berhasil diganti')
            ->assertJsonPath('data.phone_number', '6281298765432');

        $this->assertDatabaseHas('user_publics', [
            'id' => $user->id,
            'phone_number' => '6281298765432',
        ]);

        $this->assertDatabaseHas('user_identities', [
            'user_public_id' => $user->id,
            'provider' => 'phone',
            'provider_id' => '6281298765432',
        ]);

        $this->assertDatabaseHas('phone_change_requests', [
            'id' => $request->id,
            'status' => 'verified',
            'otp' => null,
        ]);
    }

    public function test_verify_ganti_nomor_hp_menolak_otp_salah(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);
        $this->makeChangeRequest($user, '1234');

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/verify-ganti-nomor-hp', [
                'phone_number' => '081298765432',
                'otp' => '9999',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Kode OTP tidak valid.');

        $this->assertDatabaseHas('user_publics', [
            'id' => $user->id,
            'phone_number' => '6281234567890',
        ]);
    }

    public function test_verify_ganti_nomor_hp_menolak_otp_kadaluarsa_dan_mengosongkan_otp(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);
        $request = $this->makeChangeRequest($user, '1234', '-1 minute');

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/verify-ganti-nomor-hp', [
                'phone_number' => '081298765432',
                'otp' => '1234',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Kode OTP telah kadaluarsa.');

        $this->assertDatabaseHas('phone_change_requests', [
            'id' => $request->id,
            'otp' => null,
            'otp_expires_at' => null,
        ]);
    }

    public function test_verify_ganti_nomor_hp_menolak_tanpa_request_aktif(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/verify-ganti-nomor-hp', [
                'phone_number' => '081298765432',
                'otp' => '1234',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Tidak ada proses perubahan nomor HP.');
    }

    public function test_verify_ganti_nomor_hp_menolak_nomor_tidak_sesuai_request(): void
    {
        $user = $this->makeUser('6281234567890');
        $this->makeProfile($user);
        $this->makeChangeRequest($user, '1234');

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/verify-ganti-nomor-hp', [
                'phone_number' => '081200000000',
                'otp' => '1234',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Nomor tidak sesuai dengan permintaan perubahan.');
    }

    public function test_verify_ganti_nomor_hp_menolak_input_tidak_lengkap(): void
    {
        $user = $this->makeUser();
        $this->makeProfile($user);

        $this->actingAs($user, 'user_public')
            ->postJson(self::BASE . '/account/verify-ganti-nomor-hp', [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Nomor handphone wajib diisi');
    }
}
