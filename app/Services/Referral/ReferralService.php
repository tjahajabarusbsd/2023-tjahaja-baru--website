<?php

namespace App\Services\Referral;

use App\Models\Notification;
use App\Models\OrderMotor;
use App\Models\Referral;
use App\Models\UserPublic;
use App\Services\Identity\IdentityVerificationService;
use App\Services\Notification\FcmService;
use App\Services\PhoneNumberService;
use App\Services\PointService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Referral pengguna:
 * - Akun baru daftar dengan kode referral → pengundang +500 Point setelah
 *   teman bertransaksi pertama dalam 30 hari; maks. 10 akun baru/bulan.
 * - Teman beli motor (STU) → pengundang +10.000 Point setelah order selesai;
 *   pengundang wajib identitas terverifikasi.
 * - Akun karyawan grup (config referral.employee_phones) tidak mendapat Point.
 */
class ReferralService
{
    public function __construct(private readonly PointService $points)
    {
    }

    public function normalizeCode(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim((string) $code)));
    }

    /** Kode referral unik per pengguna; dibuat saat pertama dibutuhkan, tidak berubah. */
    public function ensureCode(UserPublic $user): string
    {
        $current = $this->normalizeCode($user->referral_code);

        if ($current !== '') {
            return $current;
        }

        $code = '';
        do {
            $code = 'TH' . strtoupper(Str::random(6));
        } while (UserPublic::where('referral_code', $code)->exists());

        UserPublic::whereKey($user->id)->update(['referral_code' => $code]);
        $user->referral_code = $code;
        $user->syncOriginalAttribute('referral_code');

        return $code;
    }

    public function findReferrer(?string $code, ?int $excludeUserId = null): ?UserPublic
    {
        $normalized = $this->normalizeCode($code);

        if ($normalized === '') {
            return null;
        }

        $referrer = UserPublic::where('referral_code', $normalized)
            ->where('status_akun', 'aktif')
            ->first();

        if (! $referrer) {
            return null;
        }

        if ($excludeUserId !== null && (int) $referrer->id === (int) $excludeUserId) {
            return null;
        }

        return $referrer;
    }

    /**
     * Validasi kode referral saat pendaftaran. Kode tidak valid TIDAK
     * memproses pendaftaran; pengguna harus mengosongkan input referral
     * untuk melanjutkan. Kode kosong = boleh lanjut tanpa referral.
     */
    public function resolveRegistrationCode(?string $rawCode, ?UserPublic $existingUser = null): ?UserPublic
    {
        $normalized = $this->normalizeCode($rawCode);

        if ($normalized === '') {
            return null;
        }

        $referrer = $this->findReferrer($normalized, $existingUser?->id);

        if (! $referrer) {
            throw ValidationException::withMessages([
                'referral_code' => 'Kode referral tidak valid. Kosongkan kolom referral untuk melanjutkan.',
            ]);
        }

        return $referrer;
    }

    /**
     * Dipanggil saat OTP pendaftaran berhasil diverifikasi.
     */
    public function registerOnActivation(UserPublic $user): void
    {
        $code = $this->normalizeCode($user->pending_referral_code);

        if ($code === '' || $user->referral_code === $code) {
            return;
        }

        UserPublic::whereKey($user->id)->update(['pending_referral_code' => null]);
        $user->pending_referral_code = null;

        $referrer = $this->findReferrer($code, $user->id);

        if (! $referrer || Referral::where('referee_id', $user->id)->exists()) {
            return;
        }

        foreach ([Referral::TYPE_ACCOUNT, Referral::TYPE_STU] as $type) {
            Referral::firstOrCreate(
                [
                    'referrer_id' => $referrer->id,
                    'referee_id' => $user->id,
                    'type' => $type,
                ],
                [
                    'code' => $code,
                    'status' => Referral::STATUS_PENDING,
                ]
            );
        }
    }

    /**
     * Terapkan kode referral untuk pengguna yang sudah terdaftar
     * (POST /referral/apply).
     *
     * @return array<string, mixed>
     */
    public function applyCode(UserPublic $user, string $rawCode): array
    {
        $normalized = $this->normalizeCode($rawCode);

        if ($normalized === '') {
            throw ValidationException::withMessages([
                'code' => 'Kode referral wajib diisi.',
            ]);
        }

        $referrer = $this->findReferrer($normalized, $user->id);

        if (! $referrer) {
            throw ValidationException::withMessages([
                'code' => 'Kode referral tidak valid.',
            ]);
        }

        if ((int) $referrer->id === (int) $user->id) {
            throw ValidationException::withMessages([
                'code' => 'Tidak dapat memakai kode referral sendiri.',
            ]);
        }

        if (Referral::where('referee_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'code' => 'Kamu sudah pernah memakai kode referral.',
            ]);
        }

        foreach ([Referral::TYPE_ACCOUNT, Referral::TYPE_STU] as $type) {
            Referral::firstOrCreate(
                [
                    'referrer_id' => $referrer->id,
                    'referee_id' => $user->id,
                    'type' => $type,
                ],
                [
                    'code' => $normalized,
                    'status' => Referral::STATUS_PENDING,
                ]
            );
        }

        return [
            'code' => $normalized,
            'status' => Referral::STATUS_PENDING,
            'message' => 'Kode referral berhasil diterapkan.',
        ];
    }

    /**
     * Kualifikasi referral akun baru saat teman bertransaksi pertama kali.
     */
    public function qualifyAccount(UserPublic $referee): ?Referral
    {
        $pending = Referral::where('referee_id', $referee->id)
            ->where('type', Referral::TYPE_ACCOUNT)
            ->where('status', Referral::STATUS_PENDING)
            ->get();

        $qualified = null;

        foreach ($pending as $referral) {
            $created = $referral->created_at;

            if ($created && $created->lt(now()->subDays((int) config('referral.account_qualify_days', 30)))) {
                $referral->forceFill(['status' => Referral::STATUS_VOID])->save();
                continue;
            }

            $referrer = $referral->referrer;

            if (! $referrer || $referrer->status_akun !== 'aktif' || $this->isEmployeePhone($referrer->phone_number)) {
                $referral->forceFill(['status' => Referral::STATUS_VOID])->save();
                continue;
            }

            $limit = (int) config('referral.monthly_account_limit', 10);
            $usedThisMonth = Referral::where('referrer_id', $referrer->id)
                ->where('type', Referral::TYPE_ACCOUNT)
                ->where('status', Referral::STATUS_REWARDED)
                ->whereBetween('rewarded_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count();

            if ($limit > 0 && $usedThisMonth >= $limit) {
                $referral->forceFill(['status' => Referral::STATUS_VOID])->save();
                continue;
            }

            $referral->forceFill([
                'status' => Referral::STATUS_QUALIFIED,
                'qualified_at' => $referral->qualified_at ?: now(),
            ])->save();

            $this->rewardAccount($referral);
            $qualified = $referral->fresh();
        }

        return $qualified;
    }

    /** Retry referral akun yang sudah qualified tetapi belum terbayar (mis. cap harian). */
    public function rewardQualifiedFor(UserPublic $referrer): void
    {
        $rows = Referral::where('referrer_id', $referrer->id)
            ->where('type', Referral::TYPE_ACCOUNT)
            ->where('status', Referral::STATUS_QUALIFIED)
            ->get();

        foreach ($rows as $referral) {
            $this->rewardAccount($referral);
        }
    }

    private function rewardAccount(Referral $referral): void
    {
        $referrer = $referral->referrer;

        if (! $referrer || $referral->status === Referral::STATUS_REWARDED) {
            return;
        }

        if ($this->isEmployeePhone($referrer->phone_number)) {
            $referral->forceFill(['status' => Referral::STATUS_VOID])->save();
            return;
        }

        $points = (int) config('referral.account_points', 500);

        $result = $this->points->award($referrer->fresh(), $points, PointService::RULE_REFERRAL_SIGNUP, [
            'source' => $referral,
            'idempotency_key' => 'referral_account:' . $referral->id,
            'count_toward_cap' => true,
            'title' => 'Bonus referral akun baru',
            'note' => 'Teman yang kamu ajak sudah bertransaksi pertama kali.',
        ]);

        if (($result['awarded'] ?? 0) > 0 || ! empty($result['duplicate'])) {
            $referral->forceFill([
                'status' => Referral::STATUS_REWARDED,
                'rewarded_at' => $referral->rewarded_at ?: now(),
            ])->save();

            $this->notifyReferrer(
                $referrer,
                'Bonus referral akun baru',
                'Kamu mendapat +' . $points . ' Point karena teman yang kamu ajak sudah bertransaksi pertama kali.'
            );
        }
    }

    /**
     * Kualifikasi referral STU saat order motor teman berstatus completed.
     */
    public function qualifyStu(UserPublic $referee, OrderMotor $order): ?Referral
    {
        if ($order->status !== 'completed') {
            return null;
        }

        $rows = Referral::where('referee_id', $referee->id)
            ->where('type', Referral::TYPE_STU)
            ->whereIn('status', [Referral::STATUS_PENDING, Referral::STATUS_QUALIFIED])
            ->get();

        $rewarded = null;

        foreach ($rows as $referral) {
            $referrer = $referral->referrer;

            if (! $referrer || $referrer->status_akun !== 'aktif' || $this->isEmployeePhone($referrer->phone_number)) {
                $referral->forceFill(['status' => Referral::STATUS_VOID])->save();
                continue;
            }

            // Syarat penerima STU: pengundang berstatus Terverifikasi.
            if (! app(IdentityVerificationService::class)->isVerified($referrer)) {
                $referral->forceFill([
                    'status' => Referral::STATUS_QUALIFIED,
                    'qualified_at' => $referral->qualified_at ?: now(),
                ])->save();
                continue;
            }

            $this->rewardStu($referral);
            $rewarded = $referral->fresh();
        }

        return $rewarded;
    }

    /** Dipanggil setelah pengundang lolos verifikasi identitas. */
    public function rewardPendingStuForReferrer(UserPublic $referrer): void
    {
        if (! app(IdentityVerificationService::class)->isVerified($referrer)) {
            return;
        }

        $rows = Referral::where('referrer_id', $referrer->id)
            ->where('type', Referral::TYPE_STU)
            ->whereIn('status', [Referral::STATUS_PENDING, Referral::STATUS_QUALIFIED])
            ->get();

        foreach ($rows as $referral) {
            $hasCompletedOrder = OrderMotor::where('user_public_id', $referral->referee_id)
                ->where('status', 'completed')
                ->exists();

            if ($hasCompletedOrder) {
                $this->rewardStu($referral);
            }
        }
    }

    private function rewardStu(Referral $referral): void
    {
        $referrer = $referral->referrer;

        if (! $referrer || $referral->status === Referral::STATUS_REWARDED) {
            return;
        }

        $points = (int) config('referral.stu_points', 10000);

        $result = $this->points->award($referrer->fresh(), $points, PointService::RULE_REFERRAL_STU, [
            'source' => $referral,
            'idempotency_key' => 'referral_stu:' . $referral->id,
            'count_toward_cap' => false,
            'title' => 'Bonus referral beli motor',
            'note' => 'Teman yang kamu ajak membeli motor (STU).',
        ]);

        if (($result['awarded'] ?? 0) > 0 || ! empty($result['duplicate'])) {
            $referral->forceFill([
                'status' => Referral::STATUS_REWARDED,
                'rewarded_at' => $referral->rewarded_at ?: now(),
            ])->save();

            $this->notifyReferrer(
                $referrer,
                'Bonus referral beli motor',
                'Kamu mendapat +' . $points . ' Point karena teman yang kamu ajak membeli motor.'
            );
        }
    }

    /**
     * Ringkasan untuk GET /referral/me.
     *
     * @return array<string, mixed>
     */
    public function statsFor(UserPublic $user): array
    {
        $code = $this->ensureCode($user);
        $this->expireStalePending();
        $this->rewardQualifiedFor($user);

        $limit = (int) config('referral.monthly_account_limit', 10);
        $accountPoints = (int) config('referral.account_points', 500);
        $stuPoints = (int) config('referral.stu_points', 10000);

        $base = Referral::where('referrer_id', $user->id);
        $accountRewarded = (clone $base)->where('type', Referral::TYPE_ACCOUNT)->where('status', Referral::STATUS_REWARDED);
        $stuRewarded = (clone $base)->where('type', Referral::TYPE_STU)->where('status', Referral::STATUS_REWARDED);

        $usedThisMonth = (clone $accountRewarded)
            ->whereBetween('rewarded_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();
        $totalAccount = (clone $accountRewarded)->count();
        $totalStu = (clone $stuRewarded)->count();

        return [
            'code' => $code,
            'share_text' => 'Ajak teman bergabung di THETA! Daftar pakai kode referral ' . $code
                . '. Kamu dapat 500 Point setelah teman bertransaksi pertama, dan 10.000 Point bila teman membeli motor.',
            'share_url' => rtrim((string) config('app.url'), '/') . '/app/#/login/register?ref=' . $code,
            'monthly_limit' => $limit,
            'monthly_used' => $usedThisMonth,
            'monthly_remaining' => max(0, $limit - $usedThisMonth),
            'total_points_earned' => ($totalAccount * $accountPoints) + ($totalStu * $stuPoints),
            'account' => [
                'points_each' => $accountPoints,
                'pending' => (clone $base)->where('type', Referral::TYPE_ACCOUNT)->where('status', Referral::STATUS_PENDING)->count(),
                'qualified' => (clone $base)->where('type', Referral::TYPE_ACCOUNT)->where('status', Referral::STATUS_QUALIFIED)->count(),
                'rewarded' => $totalAccount,
            ],
            'stu' => [
                'points_each' => $stuPoints,
                'pending' => (clone $base)->where('type', Referral::TYPE_STU)->where('status', Referral::STATUS_PENDING)->count(),
                'qualified' => (clone $base)->where('type', Referral::TYPE_STU)->where('status', Referral::STATUS_QUALIFIED)->count(),
                'rewarded' => $totalStu,
            ],
        ];
    }

    /** Pending akun baru yang lewat 30 hari tanpa transaksi pertama ditandai void. */
    public function expireStalePending(): int
    {
        $cutoff = now()->subDays((int) config('referral.account_qualify_days', 30));

        return Referral::where('type', Referral::TYPE_ACCOUNT)
            ->where('status', Referral::STATUS_PENDING)
            ->where('created_at', '<', $cutoff)
            ->update(['status' => Referral::STATUS_VOID]);
    }

    public function isEmployeePhone(?string $phone): bool
    {
        if (! $phone) {
            return false;
        }

        $raw = (string) config('referral.employee_phones', '');

        if (trim($raw) === '') {
            return false;
        }

        $target = PhoneNumberService::normalize($phone);

        foreach (explode(',', $raw) as $item) {
            $normalized = PhoneNumberService::normalize((string) $item);

            if ($normalized !== '' && $normalized === $target) {
                return true;
            }
        }

        return false;
    }

    private function notifyReferrer(UserPublic $referrer, string $title, string $description): void
    {
        try {
            Notification::create([
                'user_public_id' => $referrer->id,
                'source_type' => Referral::class,
                'source_id' => $referrer->id,
                'category' => 'Referral',
                'title' => $title,
                'description' => $description,
                'is_read' => false,
            ]);

            app(FcmService::class)->sendToUser($referrer, $title, $description);
        } catch (Throwable $e) {
            Log::warning('Notifikasi referral gagal', [
                'user_public_id' => $referrer->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
