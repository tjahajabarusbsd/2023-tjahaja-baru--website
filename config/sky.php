<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Biaya kunjungan SKY (Service Kunjung Yamaha)
    |--------------------------------------------------------------------------
    | Dihitung dari jarak lokasi konsumen ke dealer terdekat. Rumus:
    | base + ceil(max(0, jarak_km - free_km)) * per_km.
    */
    'visit_fee' => [
        'base' => (int) env('SKY_VISIT_BASE_FEE', 15000),
        'per_km' => (int) env('SKY_VISIT_PER_KM', 3000),
        'free_km' => (int) env('SKY_VISIT_FREE_KM', 3),
    ],

    // Dealer yang melayani SKY. Hanya Sentral Yamaha Padang.
    'dealer_name' => env('SKY_DEALER_NAME', 'YAMAHA SENTRAL PADANG'),
    'dealer_id' => env('SKY_DEALER_ID'),

    // Di luar radius ini, SKY tidak tersedia.
    'max_distance_km' => 10,
];
