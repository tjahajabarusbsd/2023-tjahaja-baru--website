<?php

namespace App\Services\Merchant;

use App\Models\MerchantPasswordLog;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Ganti password akun merchant dari PWA: tanpa OTP, dibatasi 1x per 2x24 jam,
 * dan setiap perubahan dicatat untuk dilihat admin (tanpa menyimpan password).
 */
class MerchantPasswordService
{
    public const COOLDOWN_HOURS = 48;

    public function lastChangedAt(User $user): ?Carbon
    {
        $last = MerchantPasswordLog::where('user_id', $user->id)
            ->orderByDesc('changed_at')
            ->value('changed_at');

        return $last ? Carbon::parse($last) : null;
    }

    public function nextAllowedAt(User $user): ?Carbon
    {
        $last = $this->lastChangedAt($user);

        return $last ? $last->copy()->addHours(self::COOLDOWN_HOURS) : null;
    }

    public function canChange(User $user): bool
    {
        $next = $this->nextAllowedAt($user);

        return ! $next || now()->greaterThanOrEqualTo($next);
    }

    /**
     * Data ringkas untuk profil merchant (kapan terakhir diubah & kapan boleh lagi).
     *
     * @return array<string, mixed>
     */
    public function statusFor(User $user): array
    {
        $last = $this->lastChangedAt($user);
        $next = $last ? $last->copy()->addHours(self::COOLDOWN_HOURS) : null;
        $canChange = ! $next || now()->greaterThanOrEqualTo($next);

        return [
            'password_changed_at' => $last?->toIso8601String(),
            'password_changed_at_label' => $last?->translatedFormat('d F Y, H:i'),
            'password_next_change_at' => $canChange ? null : $next?->toIso8601String(),
            'password_next_change_at_label' => $canChange ? null : $next?->translatedFormat('d F Y, H:i'),
            'can_change_password' => $canChange,
            'password_cooldown_hours' => self::COOLDOWN_HOURS,
        ];
    }

    /**
     * Ubah password akun merchant. Mengembalikan log perubahan.
     *
     * @throws ValidationException
     */
    public function changePassword(
        User $user,
        string $currentPassword,
        string $newPassword,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): MerchantPasswordLog {
        if (! Hash::check($currentPassword, (string) $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Password saat ini tidak cocok.',
            ]);
        }

        if (Hash::check($newPassword, (string) $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password baru tidak boleh sama dengan password saat ini.',
            ]);
        }

        $next = $this->nextAllowedAt($user);

        if ($next && now()->lessThan($next)) {
            $remaining = now()->diff($next);
            $hours = (int) $remaining->h;
            $minutes = (int) $remaining->i;

            throw ValidationException::withMessages([
                'password' => sprintf(
                    'Password hanya dapat diganti sekali setiap 2×24 jam. Coba lagi %d jam %d menit lagi (mulai %s).',
                    $hours,
                    $minutes,
                    $next->translatedFormat('d F Y, H:i')
                ),
            ]);
        }

        return DB::transaction(function () use ($user, $newPassword, $ipAddress, $userAgent) {
            $user->password = Hash::make($newPassword);
            $user->save();

            return MerchantPasswordLog::create([
                'user_id' => $user->id,
                'merchant_id' => $user->merchant_id,
                'changed_at' => now(),
                'ip_address' => $ipAddress ? substr($ipAddress, 0, 45) : null,
                'user_agent' => $userAgent ? substr($userAgent, 0, 255) : null,
            ]);
        });
    }
}
