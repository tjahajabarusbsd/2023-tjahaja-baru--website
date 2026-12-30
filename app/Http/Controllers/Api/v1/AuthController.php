<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\MerchantLoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Services\Auth\AuthService;
use App\Services\OtpService;
use App\Services\PhoneNumberService;
use App\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function __construct(private AuthService $authService)
    {
    }

    public function register(RegisterRequest $request)
    {
        $phone = PhoneNumberService::normalize($request->phone_number);
        $existingUser = $this->authService->findUserByPhone($phone);

        if ($existingUser && $existingUser->status_akun === 'aktif') {
            return ApiResponse::error('Nomor sudah terdaftar.', 409);
        }

        if ($existingUser && $existingUser->status_akun === 'nonaktif') {
            return ApiResponse::error('Akun dengan nomor ini sudah dinonaktifkan.', 403);
        }

        $remaining = $this->authService->getOtpCooldownSeconds($existingUser);
        if ($remaining !== null) {
            return ApiResponse::error(
                "Kode OTP telah dikirim. Silakan tunggu dalam {$remaining} detik lagi.",
                429
            );
        }

        try {
            $user = $this->authService->register($request, $phone, $existingUser);
            Log::info('User ' . $user->id . ', status: ' . $user->status_akun . ', berhasil melakukan registrasi. OTP dikirim ke ' . $phone);
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        } catch (Throwable $e) {
            Log::error('Registrasi user gagal', [
                'phone' => $phone,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($e->getMessage() === 'WhatsApp API call failed.') {
                return ApiResponse::error('Gagal mengirim kode verifikasi. Silakan periksa nomor Anda dan coba lagi.', 500);
            }

            return ApiResponse::error('Terjadi kesalahan saat proses pendaftaran. Silakan coba lagi.', 500);
        }

        return ApiResponse::success(
            'Silakan verifikasi kode OTP yang telah dikirim ke WhatsApp Anda.',
            $this->authService->buildUserPayload($user, true)
        );
    }

    public function verifyOtpRegister(VerifyOtpRequest $request, OtpService $otpService)
    {
        $phone = PhoneNumberService::normalize($request->phone_number);
        $user = $this->authService->findUserByPhone($phone);

        if (!$user) {
            Log::warning('Verifikasi OTP untuk register gagal: nomor tidak ditemukan - ' . $phone);
            return ApiResponse::error('Nomor Handphone tidak ditemukan', 404);
        }

        $result = $otpService->checkOtp($user, (string) $request->otp);

        if ($result === OtpService::RESULT_MISSING) {
            Log::error('Verifikasi OTP untuk register gagal: OTP belum dikirim untuk user ' . $user->id);
            return ApiResponse::error('Kode OTP belum dikirim. Silakan minta kode OTP terlebih dahulu.', 400);
        }

        if ($result === OtpService::RESULT_EXPIRED) {
            Log::info('Kode OTP register sudah kedaluwarsa untuk user ' . $user->id . ' (Phone: ' . $phone . ')');
            return ApiResponse::error('Kode OTP sudah kedaluwarsa. Silakan minta kode baru.', 401);
        }

        if ($result === OtpService::RESULT_LOCKED) {
            Log::warning('Percobaan verifikasi OTP register terkunci untuk user ' . $user->id . ' (Phone: ' . $phone . ')');
            return ApiResponse::error(OtpService::LOCKED_MESSAGE, 429);
        }

        if ($result !== OtpService::RESULT_OK) {
            Log::warning('Percobaan verifikasi OTP register, gagal untuk user ' . $user->id . ' (Phone: ' . $phone . ')');
            return ApiResponse::error('Kode OTP salah.', 401);
        }

        try {
            $user = $this->authService->verifyRegistrationOtp($user);
            Log::info('User ' . $user->id . ' berhasil mengaktifkan akun melalui OTP.');
        } catch (Throwable $e) {
            Log::error('Proses verifikasi OTP register, gagal untuk user ' . $user->id . ': ' . $e->getMessage());
            return ApiResponse::error('Terjadi kesalahan saat verifikasi OTP', 500);
        }

        return ApiResponse::success(
            'OTP berhasil diverifikasi',
            $this->authService->buildUserPayload($user)
        );
    }

    public function login(LoginRequest $request)
    {
        $phone = PhoneNumberService::normalize($request->phone_number);
        $user = $this->authService->findUserByPhone($phone);

        if (!$user) {
            return ApiResponse::error('Nomor Handphone belum terdaftar', 404);
        }

        if ($user->status_akun === 'nonaktif') {
            return ApiResponse::error('Akun Anda sudah dinonaktifkan.', 403);
        }

        if ($user->status_akun !== 'aktif') {
            return ApiResponse::error('Akun Anda belum aktif. Silakan verifikasi OTP terlebih dahulu.', 403);
        }

        if (!Hash::check($request->password, $user->password)) {
            return ApiResponse::error('Password tidak cocok', 401);
        }

        try {
            $token = $this->authService->login($user);
        } catch (Throwable $e) {
            Log::error('Login gagal untuk user ' . $user->id . ': ' . $e->getMessage());
            return ApiResponse::error('Terjadi kesalahan saat login. Silakan coba lagi.', 500);
        }

        return ApiResponse::success(
            'Login berhasil',
            $this->authService->buildUserPayload($user, false, ['token' => $token])
        );
    }

    public function merchantLogin(MerchantLoginRequest $request)
    {
        $login = trim((string) $request->login);
        $phone = PhoneNumberService::normalize($login);

        $query = User::where('email', $login);

        if (preg_match('/^(\+62|62|0)8[1-9][0-9]{7,10}$/', $login)) {
            $query->orWhere('phone_number', $login)
                ->orWhere('phone_number', $phone);
        }

        $user = $query->first();

        if (!$user) {
            return ApiResponse::error('Akun kasir tidak ditemukan', 404);
        }

        if (!Hash::check($request->password, $user->password)) {
            return ApiResponse::error('Password tidak cocok', 401);
        }

        $user->loadMissing('merchant');

        if (!$user->merchant_id || !$user->merchant || !$user->merchant->aktif) {
            return ApiResponse::error('Akun ini belum terhubung ke merchant aktif', 403);
        }

        if (!$user->hasAnyRole(['merchant_admin', 'admin'])) {
            return ApiResponse::error('Akun ini tidak memiliki akses kasir', 403);
        }

        $token = $user->createToken('theta_pwa_cashier')->plainTextToken;

        return ApiResponse::success('Login kasir berhasil', [
            'token' => $token,
            'role' => 'cashier',
            'id' => (string) $user->id,
            'name' => (string) $user->name,
            'phone_number' => (string) $user->phone_number,
            'merchant' => [
                'id' => (string) $user->merchant->id,
                'name' => (string) $user->merchant->title,
                'image_url' => $user->merchant->image
                    ? asset($user->merchant->image)
                    : null,
            ],
        ]);
    }

    public function merchantLogout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if ($token) {
            $token->delete();
        }

        return ApiResponse::success('Logout kasir berhasil');
    }

    public function logout(Request $request)
    {
        $user = $request->user();

        $user->tokens()
            ->where('id', optional($user->currentAccessToken())->id)
            ->delete();

        return ApiResponse::success('Logout berhasil');
    }

    public function updateFcmToken(Request $request)
    {
        $validated = $request->validate([
            'fcm_token' => 'required|string|max:4096',
            'platform' => 'nullable|in:android,web,ios',
        ]);

        try {
            $this->authService->updateFcmToken(
                $request->user(),
                $validated['fcm_token'],
                $validated['platform'] ?? null,
                $request->userAgent()
            );
        } catch (Throwable $e) {
            Log::error('Gagal update FCM token: ' . $e->getMessage());

            if ($e instanceof ModelNotFoundException) {
                return ApiResponse::error('User tidak ditemukan', 404);
            }

            return ApiResponse::error('Terjadi kesalahan server', 500);
        }

        return ApiResponse::success('FCM token berhasil diperbarui');
    }

    public function removeFcmToken(Request $request)
    {
        $validated = $request->validate([
            'fcm_token' => 'required|string|max:4096',
        ]);

        try {
            $this->authService->removeFcmToken($request->user(), $validated['fcm_token']);
        } catch (Throwable $e) {
            Log::error('Gagal hapus FCM token: ' . $e->getMessage());

            if ($e instanceof ModelNotFoundException) {
                return ApiResponse::error('User tidak ditemukan', 404);
            }

            return ApiResponse::error('Terjadi kesalahan server', 500);
        }

        return ApiResponse::success('FCM token berhasil dihapus');
    }
}
