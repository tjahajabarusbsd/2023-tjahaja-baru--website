<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Token FCM per perangkat. Satu user boleh punya banyak token
 * (Android/Flutter, PWA web, iOS) sehingga kirim notifikasi tidak
 * saling menimpa seperti kolom lama user_publics.fcm_token.
 */
class UserFcmToken extends Model
{
    protected $table = 'user_fcm_tokens';

    public const PLATFORMS = ['android', 'web', 'ios'];

    protected $fillable = [
        'user_public_id',
        'token_hash',
        'token',
        'platform',
        'user_agent',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public static function normalizePlatform(?string $platform): string
    {
        $platform = strtolower(trim((string) $platform));

        return in_array($platform, self::PLATFORMS, true) ? $platform : 'android';
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }

    /**
     * Simpan/perbarui token perangkat untuk user yang sedang login.
     * Token yang sama milik akun lain dipindahkan ke user ini (perangkat ganti akun).
     */
    public static function register(
        UserPublic $user,
        string $token,
        ?string $platform = null,
        ?string $userAgent = null
    ): self {
        $token = trim($token);
        $platform = self::normalizePlatform($platform);

        $row = static::updateOrCreate(
            ['token_hash' => self::hashToken($token)],
            [
                'user_public_id' => $user->id,
                'token' => $token,
                'platform' => $platform,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'last_used_at' => now(),
            ]
        );

        // Kolom lama tetap diisi untuk kompatibilitas Flutter Android.
        if ($platform === 'android' && $user->fcm_token !== $token) {
            $user->forceFill(['fcm_token' => $token])->saveQuietly();
        }

        return $row;
    }

    /**
     * Hapus token milik user (dipanggil saat logout / hapus perangkat).
     */
    public static function removeForUser(UserPublic $user, string $token): void
    {
        $token = trim($token);

        if ($token === '') {
            return;
        }

        static::where('user_public_id', $user->id)
            ->where('token_hash', self::hashToken($token))
            ->delete();

        if ($user->fcm_token === $token) {
            $user->forceFill(['fcm_token' => null])->saveQuietly();
        }
    }

    /**
     * Daftar token aktif milik user, unik per token.
     * Jika tabel belum berisi token, fallback ke kolom lama user_publics.fcm_token.
     *
     * @return array<int, array{token: string, platform: string}>
     */
    public static function tokensFor(UserPublic $user): array
    {
        $rows = static::where('user_public_id', $user->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['token', 'platform']);

        $tokens = [];
        $seen = [];

        foreach ($rows as $row) {
            $token = trim((string) $row->token);

            if ($token === '') {
                continue;
            }

            $hash = self::hashToken($token);

            if (isset($seen[$hash])) {
                continue;
            }

            $seen[$hash] = true;
            $tokens[] = [
                'token' => $token,
                'platform' => self::normalizePlatform($row->platform),
            ];
        }

        if ($tokens === [] && filled($user->fcm_token)) {
            $tokens[] = [
                'token' => (string) $user->fcm_token,
                'platform' => 'android',
            ];
        }

        return $tokens;
    }
}
