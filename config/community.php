<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Versi teks pernyataan & syarat
    |--------------------------------------------------------------------------
    | Disimpan di baris persetujuan (club_members, club_activity_participants,
    | club_reviews) supaya persetujuan lama tetap terbaca walau teks berubah.
    */
    'terms_version' => 'v1',

    /*
    |--------------------------------------------------------------------------
    | Fokus motor klub
    |--------------------------------------------------------------------------
    | Slug disimpan di clubs.focus, label dipakai API & PWA.
    */
    'focus' => [
        'semua' => 'Semua motor',
        'maxi' => 'Maxi',
        'classy' => 'Classy',
        'sport' => 'Sport',
        'daily' => 'Daily',
        'moped' => 'Moped',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fokus klub -> kategori katalog motor
    |--------------------------------------------------------------------------
    | `nomor_rangkas` tidak menyimpan kategori; kategori diturunkan dari
    | `nama_model` lewat config/motor_category.php (kategori katalog:
    | Maxi, Classy, Matic, Sport, Moped). Slug fokus klub `daily` sama dengan
    | kategori katalog `matic`. Dipakai gate gabung klub (MotorFocusGate).
    */
    'focus_category_map' => [
        'maxi' => 'maxi',
        'classy' => 'classy',
        'sport' => 'sport',
        'daily' => 'matic',
        'moped' => 'moped',
    ],

    /*
    |--------------------------------------------------------------------------
    | Mode keanggotaan
    |--------------------------------------------------------------------------
    */
    'membership_modes' => [
        'open' => 'Terbuka',
        'approval' => 'Persetujuan admin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Rute touring contoh
    |--------------------------------------------------------------------------
    | Sama dengan prototipe: titik awal Sentral Yamaha Padang. Pengurus boleh
    | memilih salah satu atau menulis rute sendiri (kolom custom_route).
    */
    'routes' => [
        [
            'title' => 'Padang – Bukittinggi via Lembah Anai',
            'distance_km' => 95,
            'sub' => '± 95 km',
            'stops' => ['Sentral Yamaha Padang', 'Lembah Anai', 'Padang Panjang', 'Jam Gadang'],
            'bg' => '#3F6B5A',
        ],
        [
            'title' => 'Padang – Danau Singkarak – Solok',
            'distance_km' => 70,
            'sub' => '± 70 km',
            'stops' => ['Sentral Yamaha Padang', 'Sitinjau Lauik', 'Danau Singkarak', 'Solok'],
            'bg' => '#2F5F86',
        ],
        [
            'title' => 'Padang – Mandeh (Pesisir Selatan)',
            'distance_km' => 56,
            'sub' => '± 56 km',
            'stops' => ['Sentral Yamaha Padang', 'Bungus', 'Bukit Mandeh'],
            'bg' => '#2C7A7B',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Acara
    |--------------------------------------------------------------------------
    */
    'meet_times' => ['05.30', '06.30', '07.00', '15.00'],

    'quota' => [
        'min' => 5,
        'max' => 200,
        'step' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Kebijakan pengembalian dana (wajib bila biaya > 0)
    |--------------------------------------------------------------------------
    */
    'refund_policies' => [
        'full' => 'Uang kembali penuh bila acara dibatalkan penyelenggara',
        'cancel_50' => 'Kembali 50% bila peserta batal H-3',
        'none' => 'Tidak dapat dikembalikan (dijelaskan sejak awal)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Aspek penilaian klub
    |--------------------------------------------------------------------------
    | Empat bar di halaman detail klub dan tab Rating pengurus.
    | Kolom cache-nya: clubs.rating_{org,safety,cost,punctuality}.
    */
    'aspects' => [
        'org' => 'Organisasi acara',
        'safety' => 'Keselamatan',
        'cost' => 'Transparansi biaya',
        'punctuality' => 'Ketepatan waktu',
    ],

    /*
    |--------------------------------------------------------------------------
    | Warna blok inisial klub
    |--------------------------------------------------------------------------
    | Dipakai bila clubs.avatar_color kosong: dipilih dari hash nama klub.
    */
    'avatar_colors' => [
        '#1442C8', '#C25E0A', '#6A3FB5', '#1E7A4C',
        '#2F5F86', '#8A4B0B', '#0F1B2D', '#2C7A7B',
    ],

    /*
    |--------------------------------------------------------------------------
    | Penyimpanan bukti transfer & berita acara (data sensitif)
    |--------------------------------------------------------------------------
    | Disk privat; admin membuka lewat signed route, bukan URL publik.
    */
    'proof_disk' => 'local',
    'proof_dir' => 'community-proofs',
    'proof_max_kb' => 4096,
    'berita_acara_dir' => 'community-berita-acara',
    'berita_acara_max_kb' => 4096,

];
