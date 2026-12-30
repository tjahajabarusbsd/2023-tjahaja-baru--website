<?php

return [
    /* Point untuk pengundang saat teman (akun baru) bertransaksi pertama kali. */
    'account_points' => (int) env('REFERRAL_ACCOUNT_POINTS', 500),

    /* Point untuk pengundang saat teman membeli motor (menjadi STU). */
    'stu_points' => (int) env('REFERRAL_STU_POINTS', 10000),

    /* Batas waktu (hari) sejak pendaftaran untuk transaksi pertama teman. */
    'account_qualify_days' => (int) env('REFERRAL_ACCOUNT_QUALIFY_DAYS', 30),

    /* Maksimal referral akun baru yang dibayar per bulan per pengguna. */
    'monthly_account_limit' => (int) env('REFERRAL_MONTHLY_ACCOUNT_LIMIT', 10),

    /* Nomor HP karyawan grup yang tidak mendapat Point referral (pisah koma). */
    'employee_phones' => env('REFERRAL_EMPLOYEE_PHONES', ''),
];
