<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Models\UserPublic;
use App\Services\OtpService;
use App\Services\PhoneNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Alur permintaan dan verifikasi perubahan nomor HP.
 *
 * Controller hanya perlu memanggil requestChange() / verify(); seluruh
 * aturan bisnis dan state machine OTP ada di sini.
 */
final class PhoneChangeService
{
    public function __construct(private OtpService $otpService)
    {
    }

    /**
     * Kirim OTP ke nomor baru dan catat permintaan perubahan.
     *
     * @return string nomor HP yang sudah dinormalisasi
     *
     * @throws PhoneChangeException
     * @throws \App\Exceptions\WhatsAppSendException
     */
    public function requestChange(UserPublic $user, string $newPhoneNumber): string
    {
        $normalizedPhone = PhoneNumberService::normalize($newPhoneNumber);

        if ($normalizedPhone === $user->phone_number) {
            throw PhoneChangeException::sameNumber();
        }

        $phoneExists = UserPublic::query()
            ->where('phone_number', $normalizedPhone)
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($phoneExists) {
            throw PhoneChangeException::alreadyUsed();
        }

        $this->otpService->sendOtp($user, 'change_phone', $normalizedPhone);

        Log::info('OTP untuk perubahan nomor HP berhasil dikirim', [
            'user_id' => $user->id,
            'new_phone_number' => $normalizedPhone,
        ]);

        return $normalizedPhone;
    }

    /**
     * Verifikasi OTP lalu terapkan perubahan nomor HP.
     *
     * @throws PhoneChangeException
     */
    public function verify(UserPublic $user, string $phoneNumber, string $otp): void
    {
        $existingRequest = $user->phoneChangeRequest;

        if ($existingRequest === null) {
            throw PhoneChangeException::noActiveRequest();
        }

        if ($existingRequest->new_phone_number !== PhoneNumberService::normalize($phoneNumber)) {
            throw PhoneChangeException::notMatching();
        }

        $result = $this->otpService->checkOtp($existingRequest, $otp);

        if ($result === OtpService::RESULT_MISSING) {
            throw PhoneChangeException::notAvailable();
        }

        if ($result === OtpService::RESULT_EXPIRED) {
            throw PhoneChangeException::expired();
        }

        if ($result === OtpService::RESULT_LOCKED) {
            Log::warning('OTP ganti nomor HP terkunci (batas percobaan) untuk user ' . $user->id);
            throw PhoneChangeException::otpLocked();
        }

        if ($result !== OtpService::RESULT_OK) {
            Log::warning('OTP ganti nomor HP salah untuk user ' . $user->id);
            throw PhoneChangeException::invalidOtp();
        }

        DB::transaction(function () use ($user, $existingRequest): void {
            $user->update([
                'phone_number' => $existingRequest->new_phone_number,
            ]);

            $existingRequest->update([
                'otp' => null,
                'otp_expires_at' => null,
                'otp_attempts' => 0,
                'last_otp_sent_at' => null,
                'status' => 'verified',
            ]);

            $user->identities()
                ->where('provider', 'phone')
                ->update([
                    'provider_id' => $existingRequest->new_phone_number,
                ]);
        });

        Log::info('Nomor HP berhasil diganti untuk user ' . $user->id);
    }
}
