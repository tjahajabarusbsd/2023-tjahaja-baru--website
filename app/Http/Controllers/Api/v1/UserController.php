<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\EditProfileRequest;
use App\Http\Requests\RequestChangePhoneNumberRequest;
use App\Http\Requests\VerifyChangePhoneNumberRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserSummaryResource;
use App\Models\UserPublic;
use App\Services\Account\AccountDeletionService;
use App\Services\Account\AccountProfileService;
use App\Services\Account\PhoneChangeException;
use App\Services\Account\PhoneChangeService;
use App\Services\Loyalty\LoyaltyLevelService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Endpoint akun user publik: profil, password, dan perubahan nomor HP.
 *
 * Controller ini hanya mengurus HTTP: validasi ada di FormRequest,
 * aturan bisnis di App\Services\Account\*, dan format response di
 * App\Http\Resources\*.
 */
class UserController extends Controller
{
    public function __construct(
        private AccountProfileService $profileService,
        private PhoneChangeService $phoneChangeService,
        private LoyaltyLevelService $loyaltyLevels,
    ) {
    }

    public function getUser(Request $request): JsonResponse
    {
        return ApiResponse::success(
            'Data user berhasil diambil',
            (new UserSummaryResource($this->currentUser($request)))->resolve()
        );
    }

    public function getAccount(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        // Level memakai state level terjamin (PRD §11), bukan hitungan Point saja.
        $membership = $this->loyaltyLevels->membershipFor($user);

        return ApiResponse::success(
            'Data akun berhasil dimuat',
            (new AccountResource($user, $membership))->resolve()
        );
    }

    public function editProfile(EditProfileRequest $request): JsonResponse
    {
        $user = $this->currentUser($request);

        try {
            $this->profileService->update(
                $user,
                $request->validated(),
                $request->file('photo_filename')
            );
        } catch (\Throwable $e) {
            Log::error('Gagal memperbarui profil untuk user ID: ' . $user->id);
            Log::error($e);

            return ApiResponse::error('Terjadi kesalahan pada server. Gagal memperbarui profil.', 500);
        }

        return ApiResponse::success(
            'Profil berhasil diperbarui',
            (new ProfileResource($user))->resolve()
        );
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validated();

        try {
            if (!Hash::check($data['old_password'], (string) $user->password)) {
                return ApiResponse::error(
                    'Password lama yang Anda masukkan tidak cocok. Silakan periksa kembali.',
                    401
                );
            }

            $user->password = Hash::make($data['new_password']);
            $user->save();

            Log::info('Auth User dengan ID ' . $user->id . ' berhasil mengganti password.');
        } catch (\Throwable $e) {
            Log::error('Gagal mengganti password untuk Auth user ID: ' . ($user->id ?? 'unknown'));
            Log::error($e);

            return ApiResponse::error('Terjadi kesalahan pada server. Silakan coba lagi nanti.', 500);
        }

        return ApiResponse::success('Password berhasil diperbarui', [
            'id' => (string) $user->id,
            'updated_at' => $user->updated_at->toISOString(),
        ]);
    }

    public function requestChangeNomorHp(RequestChangePhoneNumberRequest $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validated();

        try {
            $normalizedPhone = $this->phoneChangeService->requestChange(
                $user,
                $data['new_phone_number']
            );
        } catch (PhoneChangeException $e) {
            return ApiResponse::error($e->getMessage(), $e->statusCode());
        } catch (Exception $e) {
            Log::error('Error during phone change request for user ' . $user->id . ': ' . $e->getMessage());

            return ApiResponse::error('Terjadi kesalahan internal pada server. Silakan coba lagi.', 500);
        }

        return ApiResponse::success('Kode OTP telah dikirim ke WhatsApp Anda', [
            'id' => $user->id,
            'new_phone_number' => $normalizedPhone,
        ]);
    }

    public function verifyChangeNomorHp(VerifyChangePhoneNumberRequest $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validated();

        try {
            $this->phoneChangeService->verify(
                $user,
                $data['phone_number'],
                $data['otp']
            );
        } catch (PhoneChangeException $e) {
            return ApiResponse::error($e->getMessage(), $e->statusCode());
        } catch (Exception $e) {
            Log::error('Gagal update nomor HP', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return ApiResponse::error('Gagal menyimpan perubahan.', 500);
        }

        return ApiResponse::success('Nomor HP berhasil diganti', [
            'id' => (string) $user->id,
            'name' => (string) $user->name,
            'phone_number' => (string) $user->phone_number,
        ]);
    }

    /**
     * User yang terautentikasi lewat guard user_public.
     */
    /** DELETE /account — nonaktifkan akun tanpa menghapus data. */
    public function deleteAccount(DeleteAccountRequest $request, AccountDeletionService $deletionService): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validated();

        if (! Hash::check((string) $data['password'], (string) $user->password)) {
            return ApiResponse::error('Password tidak sesuai.', 422);
        }

        try {
            $deletionService->deactivate($user);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        } catch (\Throwable $e) {
            Log::error('Penonaktifan akun gagal', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return ApiResponse::error('Akun gagal dinonaktifkan. Silakan coba lagi nanti.', 500);
        }

        return ApiResponse::success('Akun berhasil dinonaktifkan.', ['status_akun' => 'nonaktif']);
    }

    private function currentUser(Request $request): UserPublic
    {
        /** @var UserPublic $user */
        $user = $request->user();

        return $user;
    }
}
