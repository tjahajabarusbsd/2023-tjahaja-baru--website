<?php

namespace App\Services\Identity;

use App\Models\Notification;
use App\Models\User;
use App\Models\UserIdentityVerification;
use App\Models\UserPublic;
use App\Models\UserPublicProfile;
use App\Services\Notification\FcmService;
use App\Services\PointService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Alur verifikasi identitas (KTP + swafoto memegang KTP) yang diperiksa
 * manual admin. Satu pintu untuk pengajuan user, moderasi admin, hapus
 * dokumen (hak subjek data), retensi dokumen ditolak, dan gerbang fitur.
 */
class IdentityVerificationService
{
    public const STATUS_BELUM = 'belum';
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';

    public const GATE_MOKAS_MESSAGE = 'Verifikasi identitas dulu untuk memasang iklan motor bekas.';
    public const GATE_BPR_MESSAGE = 'Verifikasi identitas dulu untuk mengajukan Kredit Dana Tunai.';
    public const GATE_CLUB_MESSAGE = 'Verifikasi identitas dulu untuk mendaftarkan klub atau menjadi pengurus klub.';

    public function __construct(
        private readonly IdentityDocumentService $documents,
        private readonly PointService $points,
    ) {
    }

    /** Apakah akun sudah terverifikasi identitas (dibaca dari cache profil). */
    public function isVerified(UserPublic $user): bool
    {
        return UserPublicProfile::where('user_public_id', $user->id)->value('identity_status') === self::STATUS_VERIFIED;
    }

    public function latestFor(UserPublic $user): ?UserIdentityVerification
    {
        return UserIdentityVerification::where('user_public_id', $user->id)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Ringkasan status untuk GET /identity. Tidak pernah memuat path/URL foto
     * maupun NIK polos.
     *
     * @return array<string, mixed>
     */
    public function statusFor(UserPublic $user): array
    {
        $latest = $this->latestFor($user);
        $profile = UserPublicProfile::where('user_public_id', $user->id)->first();

        $profileStatus = $profile?->identity_status;
        $latestStatus = $latest?->status;

        // Status verified bersifat final. Sumber kebenaran utama adalah baris
        // pengajuan; bila cache profil tertinggal (mis. proses lanjutan admin
        // sempat gagal), pakai status terverifikasi dan perbaiki cache profil.
        if ($latestStatus === self::STATUS_VERIFIED || $profileStatus === self::STATUS_VERIFIED) {
            $status = self::STATUS_VERIFIED;

            if (! $profile || $profileStatus !== self::STATUS_VERIFIED) {
                try {
                    $profile = UserPublicProfile::firstOrCreate(
                        ['user_public_id' => $user->id],
                        ['identity_status' => self::STATUS_VERIFIED]
                    );
                    $profile->forceFill([
                        'identity_status' => self::STATUS_VERIFIED,
                        'identity_verified_at' => $profile->identity_verified_at
                            ?: ($latest?->reviewed_at ?: now()),
                        'identity_consent_at' => $profile->identity_consent_at
                            ?: $latest?->consent_at,
                    ])->save();
                } catch (Throwable $e) {
                    Log::warning('Sinkronisasi cache status verifikasi identitas gagal', [
                        'user_public_id' => $user->id,
                        'message' => $e->getMessage(),
                    ]);
                }
            }
        } else {
            $status = $profileStatus ?: ($latestStatus ?? self::STATUS_BELUM);

            if (! in_array($status, [self::STATUS_BELUM, self::STATUS_PENDING, self::STATUS_REJECTED], true)) {
                $status = $latestStatus ?? self::STATUS_BELUM;
            }
        }

        $labels = [
            self::STATUS_BELUM => 'Belum verifikasi',
            self::STATUS_PENDING => 'Menunggu verifikasi admin',
            self::STATUS_VERIFIED => 'Terverifikasi',
            self::STATUS_REJECTED => 'Ditolak',
        ];

        $verifiedAt = null;

        if ($profile?->identity_verified_at) {
            try {
                $verifiedAt = Carbon::parse($profile->identity_verified_at)->toIso8601String();
            } catch (Throwable $e) {
                $verifiedAt = null;
            }
        }

        return [
            'status' => $status,
            'status_label' => $labels[$status] ?? $status,
            'can_submit' => in_array($status, [self::STATUS_BELUM, self::STATUS_REJECTED], true),
            'catatan_admin' => $status === self::STATUS_REJECTED ? $latest?->catatan_admin : null,
            'nik_masked' => $latest?->maskedNik(),
            'submitted_at' => $latest?->created_at?->toIso8601String(),
            'reviewed_at' => $latest?->reviewed_at?->toIso8601String(),
            'verified_at' => $verifiedAt,
            'consent_version' => $latest?->consent_version,
            'has_documents' => (bool) ($latest && ($latest->foto_ktp_path || $latest->foto_selfie_path)),
        ];
    }

    /**
     * Ajukan verifikasi identitas. NIK disimpan terenkripsi (cast model),
     * foto di disk privat `identity`.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed> ringkasan status terbaru
     */
    public function submit(UserPublic $user, array $data, UploadedFile $fotoKtp, UploadedFile $fotoSelfie): array
    {
        $profile = UserPublicProfile::firstOrCreate(
            ['user_public_id' => $user->id],
            ['identity_status' => self::STATUS_BELUM]
        );

        $currentStatus = $profile->identity_status ?: self::STATUS_BELUM;
        $hasPending = UserIdentityVerification::where('user_public_id', $user->id)
            ->where('status', self::STATUS_PENDING)
            ->exists();

        if ($currentStatus === self::STATUS_VERIFIED) {
            throw ValidationException::withMessages([
                'status' => 'Akun Anda sudah terverifikasi.',
            ]);
        }

        if ($currentStatus === self::STATUS_PENDING || $hasPending) {
            throw ValidationException::withMessages([
                'status' => 'Pengajuan verifikasi masih menunggu pemeriksaan admin.',
            ]);
        }

        $nik = preg_replace('/\D/', '', (string) ($data['nik'] ?? ''));

        if (! $this->isValidNik($nik)) {
            throw ValidationException::withMessages([
                'nik' => 'NIK tidak valid. Pastikan 16 digit dan tanggal lahir di NIK benar.',
            ]);
        }

        $nikHash = UserIdentityVerification::hashNik($nik);

        $usedElsewhere = UserIdentityVerification::where('nik_hash', $nikHash)
            ->where('status', self::STATUS_VERIFIED)
            ->where('user_public_id', '!=', $user->id)
            ->exists();

        if ($usedElsewhere) {
            throw ValidationException::withMessages([
                'nik' => 'NIK sudah terverifikasi di akun lain.',
            ]);
        }

        $namaKtp = trim((string) ($data['nama_ktp'] ?? ''));

        if (! preg_match('/^(?=.*\p{L})[\p{L}\s.\'-]{3,100}$/u', $namaKtp)) {
            throw ValidationException::withMessages([
                'nama_ktp' => 'Nama sesuai KTP hanya boleh berisi huruf, spasi, titik, tanda petik, dan tanda hubung (3–100 karakter).',
            ]);
        }

        $ktpPath = null;
        $selfiePath = null;

        try {
            $ktpPath = $this->documents->storeUpload($fotoKtp, 'ktp');
            $selfiePath = $this->documents->storeUpload($fotoSelfie, 'selfie');

            $verification = DB::transaction(function () use ($user, $nik, $nikHash, $namaKtp, $ktpPath, $selfiePath, $profile) {
                $now = now();
                $consentVersion = (string) config('identity.consent_version', '2026-12');

                $verification = UserIdentityVerification::create([
                    'user_public_id' => $user->id,
                    'status' => self::STATUS_PENDING,
                    'nik' => $nik,
                    'nik_hash' => $nikHash,
                    'nama_ktp' => $namaKtp,
                    'foto_ktp_path' => $ktpPath,
                    'foto_selfie_path' => $selfiePath,
                    'consent_at' => $now,
                    'consent_version' => $consentVersion,
                ]);

                $profile->forceFill([
                    'identity_status' => self::STATUS_PENDING,
                    'identity_consent_at' => $now,
                ])->save();

                Notification::create([
                    'user_public_id' => $user->id,
                    'source_type' => UserIdentityVerification::class,
                    'source_id' => $verification->id,
                    'category' => 'Verifikasi Identitas',
                    'title' => 'Pengajuan verifikasi diterima',
                    'description' => 'Dokumen KTP dan swafoto Anda sedang diperiksa admin THETA.',
                    'is_read' => false,
                ]);

                return $verification;
            });
        } catch (Throwable $e) {
            // Jangan tinggalkan berkas yatim bila penyimpanan baris gagal.
            $this->documents->deleteDocument($ktpPath);
            $this->documents->deleteDocument($selfiePath);

            throw $e;
        }

        $this->sendUserNotification(
            $user,
            'Pengajuan verifikasi diterima',
            'Dokumen KTP dan swafoto Anda sedang diperiksa admin THETA.'
        );

        return $this->statusFor($user->fresh());
    }

    /**
     * Admin menyetujui pengajuan: status verified, isi cache profil, dan
     * beri 200 Point sekali (idempotency identity:{user_id}).
     *
     * @return array<string, mixed>
     */
    public function approve(UserIdentityVerification $verification, ?User $admin = null): array
    {
        // 1) Inti persetujuan: status pengajuan + cache profil WAJIB tersimpan
        //    dalam satu transaksi. Efek samping (Point, notifikasi, referral)
        //    dijalankan setelah commit agar kegagalan efek samping tidak
        //    membatalkan status verified.
        $verification = DB::transaction(function () use ($verification, $admin) {
            /** @var UserIdentityVerification $locked */
            $locked = UserIdentityVerification::whereKey($verification->id)->lockForUpdate()->firstOrFail();
            $user = $locked->user;

            if (! $user) {
                throw ValidationException::withMessages([
                    'user' => 'Akun pengguna untuk pengajuan ini tidak ditemukan.',
                ]);
            }

            if ($locked->status !== self::STATUS_VERIFIED) {
                $locked->forceFill([
                    'status' => self::STATUS_VERIFIED,
                    'reviewed_by' => $admin?->id,
                    'reviewed_at' => now(),
                ])->save();
            } elseif ($locked->reviewed_at === null) {
                $locked->forceFill([
                    'reviewed_by' => $admin?->id,
                    'reviewed_at' => now(),
                ])->save();
            }

            $profile = UserPublicProfile::firstOrCreate(
                ['user_public_id' => $user->id],
                ['identity_status' => self::STATUS_BELUM]
            );

            $profile->forceFill([
                'identity_status' => self::STATUS_VERIFIED,
                'identity_verified_at' => $profile->identity_verified_at ?: now(),
                'identity_consent_at' => $profile->identity_consent_at ?: $locked->consent_at,
            ])->save();

            return $locked;
        });

        $user = $verification->user;

        if (! $user) {
            return $this->statusFor($verification->user);
        }

        // 2) Point 200 sekali (idempotent). Gagal di sini tidak membatalkan verified.
        $points = (int) config('identity.points_verified', 200);

        if ($points > 0) {
            try {
                $this->points->award(
                    $user->fresh(),
                    $points,
                    PointService::RULE_IDENTITY_VERIFIED,
                    [
                        'source' => $verification,
                        'idempotency_key' => 'identity:' . $user->id,
                        'count_toward_cap' => false,
                        'title' => 'Verifikasi identitas',
                        'note' => 'KTP dan swafoto terverifikasi',
                    ]
                );
            } catch (Throwable $e) {
                Log::error('Pemberian Point verifikasi identitas gagal', [
                    'verification_id' => $verification->id,
                    'user_public_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        // 3) Notifikasi in-app + FCM sekali saat transisi verified.
        try {
            $alreadyNotified = Notification::where('user_public_id', $user->id)
                ->where('source_type', UserIdentityVerification::class)
                ->where('source_id', $verification->id)
                ->where('category', 'Verifikasi Identitas')
                ->where('title', 'Identitas terverifikasi')
                ->exists();

            if (! $alreadyNotified) {
                Notification::create([
                    'user_public_id' => $user->id,
                    'source_type' => UserIdentityVerification::class,
                    'source_id' => $verification->id,
                    'category' => 'Verifikasi Identitas',
                    'title' => 'Identitas terverifikasi',
                    'description' => 'Verifikasi identitas Anda disetujui admin THETA.'
                        . ($points > 0 ? ' +' . $points . ' Point.' : ''),
                    'is_read' => false,
                ]);

                $this->sendUserNotification(
                    $user,
                    'Identitas terverifikasi',
                    'Verifikasi identitas Anda disetujui admin THETA.'
                );
            }
        } catch (Throwable $e) {
            Log::warning('Notifikasi verifikasi identitas gagal', [
                'verification_id' => $verification->id,
                'message' => $e->getMessage(),
            ]);
        }

        // 4) Referral STU yang menunggu verifikasi pengundang.
        try {
            app(\App\Services\Referral\ReferralService::class)
                ->rewardPendingStuForReferrer($user->fresh());
        } catch (Throwable $e) {
            Log::warning('Reward referral STU setelah verifikasi gagal', [
                'user_public_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }

        return $this->statusFor($user->fresh());
    }

    /**
     * Admin menolak pengajuan. Catatan wajib; foto belum dihapus (retensi
     * dihapus oleh perintah harian setelah retention_days_rejected hari).
     *
     * @return array<string, mixed>
     */
    public function reject(UserIdentityVerification $verification, string $catatan, ?User $admin = null): array
    {
        $catatan = trim($catatan);

        if ($catatan === '') {
            throw ValidationException::withMessages([
                'catatan_admin' => 'Catatan penolakan wajib diisi.',
            ]);
        }

        $result = DB::transaction(function () use ($verification, $catatan, $admin) {
            /** @var UserIdentityVerification $locked */
            $locked = UserIdentityVerification::whereKey($verification->id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'status' => self::STATUS_REJECTED,
                'catatan_admin' => $catatan,
                'reviewed_by' => $admin?->id,
                'reviewed_at' => now(),
            ])->save();

            $profile = UserPublicProfile::firstOrCreate(
                ['user_public_id' => $locked->user_public_id],
                ['identity_status' => self::STATUS_BELUM]
            );

            $profile->forceFill([
                'identity_status' => self::STATUS_REJECTED,
            ])->save();

            $alreadyNotified = Notification::where('user_public_id', $locked->user_public_id)
                ->where('source_type', UserIdentityVerification::class)
                ->where('source_id', $locked->id)
                ->where('category', 'Verifikasi Identitas')
                ->where('title', 'Verifikasi identitas ditolak')
                ->exists();

            if (! $alreadyNotified) {
                Notification::create([
                    'user_public_id' => $locked->user_public_id,
                    'source_type' => UserIdentityVerification::class,
                    'source_id' => $locked->id,
                    'category' => 'Verifikasi Identitas',
                    'title' => 'Verifikasi identitas ditolak',
                    'description' => 'Verifikasi identitas Anda ditolak. Alasan: ' . $catatan,
                    'is_read' => false,
                ]);
            }

            return ['verification' => $locked, 'notified' => $alreadyNotified];
        });

        if (! $result['notified'] && $result['verification']->user) {
            $this->sendUserNotification(
                $result['verification']->user,
                'Verifikasi identitas ditolak',
                'Verifikasi identitas Anda ditolak. Alasan: ' . $catatan
            );
        }

        return $this->statusFor($result['verification']->user);
    }

    /**
     * User menghapus dokumen yang tersimpan (hak subjek data). Status
     * verifikasi dipertahankan.
     *
     * @return array{deleted:int}
     */
    public function deleteDocuments(UserPublic $user): array
    {
        $rows = UserIdentityVerification::where('user_public_id', $user->id)
            ->where(function ($q) {
                $q->whereNotNull('foto_ktp_path')->orWhereNotNull('foto_selfie_path');
            })
            ->get();

        $deleted = 0;

        foreach ($rows as $row) {
            $this->documents->deleteDocument($row->foto_ktp_path);
            $this->documents->deleteDocument($row->foto_selfie_path);

            $row->forceFill([
                'foto_ktp_path' => null,
                'foto_selfie_path' => null,
                'dokumen_dihapus_at' => now(),
            ])->save();

            $deleted++;
        }

        return ['deleted' => $deleted];
    }

    /**
     * Hapus dokumen pengajuan yang ditolak setelah masa retensi.
     *
     * @return array{deleted:int}
     */
    public function cleanupRejectedDocuments(): array
    {
        $days = (int) config('identity.retention_days_rejected', 30);
        $cutoff = now()->subDays(max(1, $days));

        $rows = UserIdentityVerification::where('status', self::STATUS_REJECTED)
            ->whereNull('dokumen_dihapus_at')
            ->where(function ($q) {
                $q->whereNotNull('foto_ktp_path')->orWhereNotNull('foto_selfie_path');
            })
            ->where(function ($q) use ($cutoff) {
                $q->where('reviewed_at', '<=', $cutoff)
                    ->orWhere(function ($q2) use ($cutoff) {
                        $q2->whereNull('reviewed_at')->where('created_at', '<=', $cutoff);
                    });
            })
            ->get();

        $deleted = 0;

        foreach ($rows as $row) {
            $this->documents->deleteDocument($row->foto_ktp_path);
            $this->documents->deleteDocument($row->foto_selfie_path);

            $row->forceFill([
                'foto_ktp_path' => null,
                'foto_selfie_path' => null,
                'dokumen_dihapus_at' => now(),
            ])->save();

            $deleted++;
        }

        return ['deleted' => $deleted];
    }

    /**
     * Validasi format NIK: 16 digit, bukan digit berulang, digit 7–12
     * (DDMMYY) merupakan tanggal lahir yang masuk akal.
     */
    public function isValidNik(string $nik): bool
    {
        if (! preg_match('/^\d{16}$/', $nik)) {
            return false;
        }

        if (preg_match('/^(\d)\1{15}$/', $nik)) {
            return false;
        }

        $day = (int) substr($nik, 6, 2);
        $month = (int) substr($nik, 8, 2);
        $year = (int) substr($nik, 10, 2);

        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return false;
        }

        return checkdate($month, $day, 2000 + $year) || checkdate($month, $day, 1900 + $year);
    }

    private function sendUserNotification(UserPublic $user, string $title, string $body): void
    {
        try {
            app(FcmService::class)->sendToUser($user, $title, $body);
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim FCM notifikasi verifikasi identitas', [
                'user_public_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
