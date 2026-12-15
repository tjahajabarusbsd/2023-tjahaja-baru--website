<?php

return [
    /*
    | Disk penyimpanan dokumen identitas (KTP, KK, swafoto). WAJIB privat:
    | jangan pernah menaruhnya di disk yang root-nya public_path().
    */
    'disk' => env('IDENTITY_DISK', 'identity'),

    /* Batas ukuran tiap file unggahan (KB). */
    'max_kb' => (int) env('IDENTITY_MAX_KB', 5120),

    /* Pengajuan yang ditolak: foto dihapus otomatis setelah N hari. */
    'retention_days_rejected' => (int) env('IDENTITY_RETENTION_DAYS', 30),

    /* Versi teks persetujuan; ikut disimpan di setiap pengajuan. */
    'consent_version' => env('IDENTITY_CONSENT_VERSION', '2026-12'),

    /* Point sekali saat identitas disetujui (Pitch: "lengkapi profil & verifikasi"). */
    'points_verified' => (int) env('IDENTITY_POINTS_VERIFIED', 200),
];
