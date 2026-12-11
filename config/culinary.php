<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Radius pencarian (km)
    |--------------------------------------------------------------------------
    | Sesuai prototipe: daftar hanya menampilkan tempat dalam radius 20 km
    | dari lokasi pengguna. Bila koordinat pengguna tidak tersedia, filter
    | radius dilewati dan urutan jatuh ke "ulasan terbanyak".
    */
    'radius_default' => (int) env('CULINARY_RADIUS_KM', 20),
    'radius_max' => 50,

    /*
    |--------------------------------------------------------------------------
    | Batas per ulasan
    |--------------------------------------------------------------------------
    */
    'max_menu_per_review' => 5,
    'max_photos_per_review' => 5, // satu foto per menu
    'max_reviews_per_day' => 5,
    'receipt_max_age_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Penyimpanan struk (data sensitif)
    |--------------------------------------------------------------------------
    | Disk privat; admin membuka lewat signed route, bukan URL publik.
    */
    'receipt_disk' => 'local',
    'receipt_retention_months' => 12,

    /*
    |--------------------------------------------------------------------------
    | Ketentuan ulasan
    |--------------------------------------------------------------------------
    | Menaikkan versi membuat ulasan lama tetap tercatat pada versi yang
    | disetujui saat itu.
    */
    'terms_version' => 'v1',

    /*
    |--------------------------------------------------------------------------
    | Jenis tempat
    |--------------------------------------------------------------------------
    | Slug disimpan di culinary_places.type, label dipakai API & PWA.
    */
    'types' => [
        'kafe' => 'Kafe',
        'resto_padang' => 'Resto Padang',
        'resto_sunda' => 'Resto Sunda',
        'bakery' => 'Bakery',
        'warkop' => 'Warkop Tradisional',
        'oriental' => 'Oriental',
        'bakso_mie' => 'Bakso & Mie',
    ],

    /*
    |--------------------------------------------------------------------------
    | Palet warna kartu
    |--------------------------------------------------------------------------
    | Warna blok/avatar ditentukan dari id tempat agar konsisten antara
    | daftar menu, daftar tempat, dan halaman detail.
    */
    'colors' => [
        '#C98B5A', '#B8733F', '#D9A066', '#7FA88A',
        '#E9C9A3', '#8E6E53', '#C2553F', '#2F5F86',
    ],

    /*
    |--------------------------------------------------------------------------
    | Point ulasan
    |--------------------------------------------------------------------------
    | 50 untuk menu pertama, +10 per menu tambahan, +10 per foto makanan,
    | +10 bila tiga aspek ulasan tempat lengkap. Ikut batas harian Point.
    */
    'points' => [
        'base' => 50,
        'extra_menu' => 10,
        'photo' => 10,
        'place_review' => 10,
    ],

];
