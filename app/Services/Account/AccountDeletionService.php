<?php

namespace App\Services\Account;

use App\Models\ApparelOrder;
use App\Models\AccessoryOrder;
use App\Models\BookingService;
use App\Models\BprCreditApplication;
use App\Models\MokasAd;
use App\Models\OrderMotor;
use App\Models\UserFcmToken;
use App\Models\UserPublic;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menonaktifkan akun pengguna tanpa menghapus datanya.
 * Akun diblokir bila masih ada transaksi yang belum selesai.
 */
class AccountDeletionService
{
    /**
     * Daftar transaksi aktif yang menghalangi penonaktifan akun.
     *
     * @return array<int, string>
     */
    public function activeTransactions(UserPublic $user): array
    {
        $active = [];

        $hasBooking = BookingService::where('user_id', $user->id)
            ->whereIn('status', BookingService::ACTIVE_STATUSES)
            ->exists();
        if ($hasBooking) {
            $active[] = 'Booking servis aktif';
        }

        $hasStoreOrder = AccessoryOrder::where('user_public_id', $user->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists()
            || ApparelOrder::where('user_public_id', $user->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();
        if ($hasStoreOrder) {
            $active[] = 'Pesanan toko aktif';
        }

        $hasMotorOrder = OrderMotor::where('user_public_id', $user->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();
        if ($hasMotorOrder) {
            $active[] = 'Pesanan motor aktif';
        }

        $hasBpr = BprCreditApplication::where('user_public_id', $user->id)
            ->whereIn('status', BprCreditApplication::ACTIVE_STATUSES)
            ->exists();
        if ($hasBpr) {
            $active[] = 'Pengajuan Dana Tunai aktif';
        }

        $hasMokasAd = MokasAd::where('user_public_id', $user->id)
            ->where('status', 'pending')
            ->exists();
        if ($hasMokasAd) {
            $active[] = 'Iklan motor bekas menunggu tinjauan';
        }

        return $active;
    }

    /**
     * Nonaktifkan akun: status_akun = nonaktif, cabut sesi & token push.
     * Data profil, dokumen, dan riwayat transaksi TIDAK dihapus.
     */
    public function deactivate(UserPublic $user): void
    {
        DB::transaction(function () use ($user) {
            $locked = UserPublic::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $active = $this->activeTransactions($locked);

            if (! empty($active)) {
                throw ValidationException::withMessages([
                    'account' => 'Akun tidak dapat dinonaktifkan karena masih ada transaksi aktif: '
                        . implode(', ', $active)
                        . '. Selesaikan atau batalkan transaksi tersebut terlebih dahulu.',
                ]);
            }

            $locked->tokens()->delete();
            UserFcmToken::where('user_public_id', $locked->id)->delete();
            $locked->forceFill([
                'status_akun' => 'nonaktif',
                'fcm_token' => null,
                'otp' => null,
                'otp_expires_at' => null,
                'otp_attempts' => 0,
                'remember_token' => null,
            ])->saveQuietly();
        });
    }
}
