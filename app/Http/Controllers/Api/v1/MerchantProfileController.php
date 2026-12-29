<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\MerchantChangePasswordRequest;
use App\Services\Merchant\MerchantPasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MerchantProfileController extends Controller
{
    public function __construct(private MerchantPasswordService $passwordService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $merchant = $user->merchant;

        return ApiResponse::success('Profil merchant berhasil diambil', array_merge([
            'id' => (string) $merchant->id,
            'name' => (string) $merchant->title,
            'image_url' => $merchant->image ? asset($merchant->image) : null,
            'phone' => $merchant->merchant_phone,
            'address' => $merchant->lokasi,
            'aktif' => (bool) $merchant->aktif,
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'phone_number' => (string) $user->phone_number,
            ],
        ], $this->passwordService->statusFor($user)));
    }

    /**
     * Ganti password merchant dari PWA: tanpa OTP, batas 1x per 2x24 jam.
     * Perubahan hanya dicatat (waktu, IP, perangkat) di log admin — password tidak.
     */
    public function changePassword(MerchantChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        try {
            $this->passwordService->changePassword(
                $user,
                (string) $data['current_password'],
                (string) $data['password'],
                $request->ip(),
                $request->userAgent()
            );
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal ganti password merchant', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return ApiResponse::error('Password gagal diubah. Coba lagi nanti.', 500);
        }

        return ApiResponse::success(
            'Password berhasil diubah. Perubahan ini tercatat untuk admin tanpa menyimpan password.',
            $this->passwordService->statusFor($user)
        );
    }
}
