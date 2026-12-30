<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Nilai tukar Point
    |--------------------------------------------------------------------------
    | 1 Point = Rp 10. Dipakai untuk menampilkan padanan rupiah di aplikasi.
    */
    'value_per_point' => (int) env('POINT_VALUE_RUPIAH', 10),

    /*
    |--------------------------------------------------------------------------
    | Scan voucher oleh konsumen (sementara)
    |--------------------------------------------------------------------------
    | Selama belum ada akun kasir, pemilik voucher boleh memindai QR
    | voucher miliknya sendiri. Matikan (false) saat akun kasir merchant
    | sudah tersedia supaya voucher hanya bisa dipakai oleh kasir merchant.
    */
    // Sejak akun kasir merchant tersedia (K2), self-redeem dimatikan secara default.
    'voucher_self_redeem_enabled' => (bool) env('VOUCHER_SELF_REDEEM_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Batas perolehan Point aktivitas per hari
    |--------------------------------------------------------------------------
    | Berlaku untuk check-in, scan QR, hadiah event, dan aktivitas lain.
    | Point dari belanja (rule shop_purchase) tidak dihitung ke batas ini.
    */
    'daily_activity_cap' => (int) env('POINT_DAILY_CAP', 1000),

    /*
    |--------------------------------------------------------------------------
    | Aturan perolehan
    |--------------------------------------------------------------------------
    */
    'checkin_points' => 5,

    'rules' => [
        'daily_checkin' => [
            'label' => 'Check-in harian',
            'points' => 5,
        ],
        'qr_scan' => [
            'label' => 'Scan QR merchant',
            'points' => null, // mengikuti kolom qrcodes.poin
        ],
        'event_checkin' => [
            'label' => 'Hadir event',
            'points' => 100,
        ],
        'ontime_service' => [
            'label' => 'Servis tepat waktu di dealer',
            'points' => 300,
            'max_per_year' => 4,
        ],
        'profile_complete' => [
            'label' => 'Lengkapi profil + tambah motor',
            'points' => 200,
        ],
        'weekly_mission' => [
            'label' => 'Misi mingguan',
            'points' => null, // mengikuti nominal tiap misi di weekly_missions
        ],
        'culinary_review' => [
            'label' => 'Ulasan kuliner berstruk',
            // Dinamis: 50 + 10 per menu tambahan + 10 per foto + 10 ulasan tempat.
            'points' => null,
        ],
        'identity_verified' => [
            'label' => 'Verifikasi identitas',
            'points' => 200,
        ],
        'referral_signup' => [
            'label' => 'Ajak teman bergabung',
            'points' => 500,
        ],
        'referral_stu' => [
            'label' => 'Referral beli motor (STU)',
            'points' => 10000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Misi mingguan
    |--------------------------------------------------------------------------
    | Periode Senin-Minggu. Tiga misi ringan di bawah ini dihitung otomatis
    | dari aksi nyata. Nominal Point bebas diubah di sini.
    */
    'weekly_missions' => [
        [
            'key' => 'review_2_menus',
            'title' => 'Ulas 2 menu kuliner',
            'description' => 'Ulasan disetujui admin minggu ini',
            'metric' => 'culinary_review_menus',
            'target' => 2,
            'points' => 25,
        ],
        [
            'key' => 'store_order_1',
            'title' => 'Belanja di Theta Mart',
            'description' => '1 transaksi QR Code Struk selesai minimal Rp 50.000',
            'metric' => 'receipt_transaction_confirmed',
            'target' => 1,
            'points' => 25,
        ],
        [
            'key' => 'checkin_3_days',
            'title' => 'Check-in 3 hari',
            'description' => 'Check-in di 3 hari berbeda minggu ini',
            'metric' => 'daily_checkin_days',
            'target' => 3,
            'points' => 25,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Masa berlaku Point
    |--------------------------------------------------------------------------
    */
    'expiry_months' => 12,

    // Pengingat Point akan hangus (hari sebelum tanggal kedaluwarsa).
    'expiry_reminder_days' => [30, 7],
];
