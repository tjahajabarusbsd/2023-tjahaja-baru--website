<?php

namespace App\Services\Notification;

use App\Models\UserFcmToken;
use App\Models\UserPublic;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Factory;

class FcmService
{
  /**
   * Kirim notifikasi ke satu token perangkat (kompatibilitas lama).
   * $platform menentukan bentuk payload: 'web' dapat notifikasi Web Push
   * yang tampil di PWA, selain itu data-only seperti Flutter sebelumnya.
   */
  public function send($deviceToken, $title, $body, array $data = [], ?string $platform = null)
  {
    $this->deliver($deviceToken, $title, $body, $data, $platform);
  }

  /**
   * Kirim notifikasi ke semua perangkat milik user (Android/Flutter + PWA web).
   * Token yang ditolak FCM sebagai tidak valid dihapus otomatis dari tabel.
   *
   * @return array{sent: int, failed: int, removed: int}
   */
  public function sendToUser(?UserPublic $user, string $title, string $body, array $data = []): array
  {
    if (!$user) {
      return ['sent' => 0, 'failed' => 0, 'removed' => 0];
    }

    $tokens = UserFcmToken::tokensFor($user);

    if ($tokens === []) {
      Log::warning('User tidak punya FCM token, notifikasi tidak dikirim.', ['user_id' => $user->id]);

      return ['sent' => 0, 'failed' => 0, 'removed' => 0];
    }

    $sent = 0;
    $failed = 0;
    $removed = 0;

    foreach ($tokens as $row) {
      $result = $this->deliver($row['token'], $title, $body, $data, $row['platform']);

      if ($result['ok']) {
        $sent++;
        continue;
      }

      $failed++;

      if ($result['invalid']) {
        $wasLegacyToken = $user->fcm_token === $row['token'];

        $deleted = UserFcmToken::where('user_public_id', $user->id)
          ->where('token_hash', UserFcmToken::hashToken($row['token']))
          ->delete();

        if ($wasLegacyToken) {
          $user->forceFill(['fcm_token' => null])->saveQuietly();
        }

        if ($deleted > 0 || $wasLegacyToken) {
          $removed++;
          Log::warning('FCM token tidak valid, dihapus', [
            'user_id' => $user->id,
            'platform' => $row['platform'],
          ]);
        }
      }
    }

    return ['sent' => $sent, 'failed' => $failed, 'removed' => $removed];
  }

  public function sendToTopic($topic, $title, $body, array $data = [])
  {
    try {
      $factory = (new Factory)
        ->withServiceAccount(config('services.firebase.credentials.file'));

      $messaging = $factory->createMessaging();

      $payload = array_merge($data, [
        'title' => $title,
        'body' => $body,
      ]);

      $message = [
        'topic' => $topic,
        'data' => array_map('strval', $payload),
        'android' => [
          'priority' => 'high',
        ],
      ];

      $messaging->send($message);

      Log::info("FCM notification sent to topic: {$topic} | title: {$title}");
    } catch (\Exception $e) {
      Log::error("Gagal mengirim FCM topic: {$topic} | title: {$title} | error: " . $e->getMessage());
    }
  }

  /**
   * @return array{ok: bool, invalid: bool}
   */
  protected function deliver($deviceToken, $title, $body, array $data = [], ?string $platform = null): array
  {
    if (!$deviceToken) {
      Log::warning('User tidak punya FCM token, notifikasi tidak dikirim.');

      return ['ok' => false, 'invalid' => false];
    }

    $platform = UserFcmToken::normalizePlatform($platform);

    try {
      $factory = (new Factory)
        ->withServiceAccount(config('services.firebase.credentials.file'));

      $messaging = $factory->createMessaging();

      $message = $this->buildMessage($deviceToken, $title, $body, $data, $platform);

      $messaging->send($message);

      Log::info("FCM notification sent to token: {$deviceToken} | platform: {$platform} | title: {$title}");

      return ['ok' => true, 'invalid' => false];
    } catch (\Throwable $e) {
      $errorMessage = $e->getMessage();
      $invalid = $this->isInvalidTokenError($errorMessage);

      Log::error("Gagal mengirim FCM notifikasi ke token {$deviceToken} | title: {$title} | error: " . $errorMessage);

      return ['ok' => false, 'invalid' => $invalid];
    }
  }

  /**
   * Bentuk pesan FCM sesuai platform. Web Push membawa notification + webpush
   * (icon, link PWA); Android/Flutter tetap data-only seperti sebelumnya.
   *
   * @param array<string, mixed> $data
   * @return array<string, mixed>
   */
  protected function buildMessage($deviceToken, string $title, string $body, array $data = [], ?string $platform = null): array
  {
    $platform = UserFcmToken::normalizePlatform($platform);

    $payload = array_merge($data, [
      'title' => $title,
      'body' => $body,
    ]);

    $message = [
      'token' => $deviceToken,
      'data' => array_map('strval', $payload),
    ];

    if ($platform === 'web') {
      // Web Push: PWA menampilkan notifikasi dari payload ini lewat sw.js.
      $message['notification'] = [
        'title' => $title,
        'body' => $body,
      ];
      $message['webpush'] = [
        'headers' => [
          'Urgency' => 'high',
          'TTL' => '3600',
        ],
        'notification' => [
          'title' => $title,
          'body' => $body,
          'icon' => $this->webIconUrl(),
        ],
        'fcm_options' => [
          'link' => $this->webLinkUrl($data['url'] ?? null),
        ],
      ];
    } else {
      // Android/Flutter tetap data-only supaya handler aplikasi tidak berubah.
      $message['android'] = [
        'priority' => 'high',
      ];
    }

    return $message;
  }

  protected function isInvalidTokenError(string $message): bool
  {
    $message = strtolower($message);

    foreach ([
      'unregistered',
      'notregistered',
      'registration-token-not-registered',
      'requested entity was not found',
      'invalid registration token',
      'invalid argument',
    ] as $needle) {
      if (str_contains($message, $needle)) {
        return true;
      }
    }

    return false;
  }

  protected function webIconUrl(): string
  {
    return rtrim((string) config('app.url'), '/') . '/app/icons/icon-192.png';
  }

  protected function webLinkUrl(?string $path): string
  {
    $path = trim((string) $path);

    if ($path === '') {
      $path = '/app/';
    }

    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
      return $path;
    }

    if (!str_starts_with($path, '/')) {
      $path = '/' . $path;
    }

    return rtrim((string) config('app.url'), '/') . $path;
  }
}
