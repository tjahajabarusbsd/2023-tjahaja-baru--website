<?php

namespace App\Http\Middleware;

use App\Models\UserPublic;
use App\Services\PhoneNumberService;
use App\Services\Referral\ReferralService;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Middleware khusus POST /auth/register:
 * 1. Validasi kode referral lebih dulu. Kode tidak valid langsung 422 tanpa
 *    memakai kuota OTP, sehingga pengguna bisa mengosongkan input referral
 *    lalu langsung mengirim ulang pendaftaran.
 * 2. Baru setelah itu terapkan batas OTP yang sama dengan limiter `otp-send`
 *    (kuota harian per nomor, cooldown 1/menit per nomor, 10/menit per IP).
 */
class ValidateReferralCode
{
    public function handle($request, Closure $next)
    {
        $rawCode = $request->input('referral_code');
        $existingUser = null;
        $phone = $request->input('phone_number');

        if (is_string($phone) && trim($phone) !== '') {
            $existingUser = UserPublic::where('phone_number', PhoneNumberService::normalize($phone))->first();
        }

        if (is_string($rawCode) && trim($rawCode) !== '') {
            try {
                app(ReferralService::class)->resolveRegistrationCode($rawCode, $existingUser);
            } catch (ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->validator->errors()->first(),
                    'data' => null,
                ], 422);
            }
        }

        $rawKey = $request->input('phone_number')
            ?? $request->input('email')
            ?? $request->ip();

        if (is_string($rawKey) && PhoneNumberService::looksLikePhone($rawKey)) {
            $key = PhoneNumberService::normalize($rawKey);
        } else {
            $key = (string) $rawKey;
        }

        $formatRetryAfter = function (int $seconds) {
            if ($seconds >= 3600) {
                return (int) ceil($seconds / 3600) . ' jam';
            } elseif ($seconds >= 60) {
                return (int) ceil($seconds / 60) . ' menit';
            }
            return $seconds . ' detik';
        };

        $dailyKey = 'otp-daily:' . $key;
        if (RateLimiter::tooManyAttempts($dailyKey, 10)) {
            $retryAfter = RateLimiter::availableIn($dailyKey);
            Log::channel('otp_ratelimit')->warning('OTP rate limit: kuota harian tercapai', [
                'key' => $key,
                'ip' => $request->ip(),
                'route' => $request->path(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Batas permintaan OTP hari ini sudah tercapai. Coba lagi dalam ' . $formatRetryAfter($retryAfter) . '.',
                'data' => ['retry_after' => $retryAfter],
            ], 429, ['Retry-After' => $retryAfter]);
        }

        $cooldownKey = 'otp-cooldown:' . $key;
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $retryAfter = RateLimiter::availableIn($cooldownKey);
            Log::channel('otp_ratelimit')->warning('OTP rate limit: cooldown terkena', [
                'key' => $key,
                'ip' => $request->ip(),
                'route' => $request->path(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Tunggu ' . $formatRetryAfter($retryAfter) . ' lagi sebelum meminta kode OTP.',
                'data' => ['retry_after' => $retryAfter],
            ], 429, ['Retry-After' => $retryAfter]);
        }

        $ipKey = 'otp-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 10)) {
            $retryAfter = RateLimiter::availableIn($ipKey);
            Log::channel('otp_ratelimit')->warning('OTP rate limit: batas per IP tercapai', [
                'key' => $key,
                'ip' => $request->ip(),
                'route' => $request->path(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak permintaan OTP. Coba lagi dalam ' . $formatRetryAfter($retryAfter) . '.',
                'data' => ['retry_after' => $retryAfter],
            ], 429, ['Retry-After' => $retryAfter]);
        }

        RateLimiter::hit($dailyKey, 86400);
        RateLimiter::hit($cooldownKey, 60);
        RateLimiter::hit($ipKey, 60);

        return $next($request);
    }
}
