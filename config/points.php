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
    'voucher_self_redeem_enabled' => (bool) env('VOUCHER_SELF_REDEEM_ENABLED', true),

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
        'culinary_review' => [
            'label' => 'Ulasan kuliner berstruk',
            // Dinamis: 50 + 10 per menu tambahan + 10 per foto + 10 ulasan tempat.
            'points' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Masa berlaku Point
    |--------------------------------------------------------------------------
    */
    'expiry_months' => 12,
];
