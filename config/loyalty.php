<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Level loyalitas THETA
    |--------------------------------------------------------------------------
    | Level dihitung dari Point yang DIDAPAT dalam 12 bulan terakhir, bukan
    | saldo. Syarat transaksi memakai scan QR merchant terverifikasi; syarat
    | servis memakai booking yang selesai.
    */
    // Sumber transaksi yang dihitung sebagai transaksi terverifikasi
    // (syarat Gold). Ulasan kuliner disiapkan sebagai sumber opsional untuk
    // tahap berikutnya, belum diaktifkan.
    'verified_transaction_sources' => [
        'qr_merchant' => false,
        'store_order' => true,
        'receipt_transaction' => true,
        'culinary_review' => false,
    ],

    // Minimal nilai pesanan toko yang dihitung sebagai transaksi terverifikasi.
    'store_order_min_verified' => 50000,

    // Minimal total belanja struk (QR Code Struk) yang dihitung terverifikasi.
    'receipt_min_verified' => 50000,

    // Peringatan sebelum review level (hari).
    'level_review_warning_days' => [60, 30],

    'tiers' => [
        [
            'slug' => 'bronze',
            'name' => 'Bronze',
            'min_points' => 0,
            'max_points' => 1999,
            'min_transactions' => 0,
            'min_ontime_services' => 0,
            'shop_multiplier' => 1.00,
            'color' => '#B08D57',
            'voucher_service' => 2,
            'benefits' => [
                'Point dari semua aktivitas',
                'Deal harian',
                'Pengingat oli dan pajak STNK',
            ],
        ],
        [
            'slug' => 'silver',
            'name' => 'Silver',
            'min_points' => 2000,
            'max_points' => 5999,
            'min_transactions' => 0,
            'min_ontime_services' => 0,
            'shop_multiplier' => 1.00,
            'color' => '#9AA6B5',
            'voucher_service' => 4,
            'benefits' => [
                'Semua keuntungan Bronze',
                'Voucher ulang tahun',
                'Deal khusus Silver',
            ],
        ],
        [
            'slug' => 'gold',
            'name' => 'Gold',
            'min_points' => 6000,
            'max_points' => 14999,
            'min_transactions' => 6,
            'min_ontime_services' => 0,
            'shop_multiplier' => 1.25,
            'color' => '#D4A017',
            'voucher_service' => 6,
            'benefits' => [
                'Semua keuntungan Silver',
                'Antrean servis prioritas',
                'Point belanja x1,25',
            ],
        ],
        [
            'slug' => 'platinum',
            'name' => 'Platinum',
            'min_points' => 15000,
            'max_points' => null,
            'min_transactions' => 0,
            'min_ontime_services' => 2,
            'shop_multiplier' => 1.50,
            'color' => '#E5E4E2',
            'voucher_service' => 10,
            'benefits' => [
                'Semua keuntungan Gold',
                'Antar-jemput motor servis',
                'Point belanja x1,5',
                'Event eksklusif',
            ],
        ],
    ],
];
