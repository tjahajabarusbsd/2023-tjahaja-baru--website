<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_APP_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT'),
    ],

    'firebase' => [
        'credentials' => [
            'file' => env('FIREBASE_CREDENTIALS'),
        ],
    ],

    'n8n' => [
        'enabled' => env('N8N_ENABLED', false),
        'webhook' => env('N8N_WEBHOOK'),
        'token' => env('N8N_TOKEN'),
    ],

    'whatsapp' => [
        'token' => env('TOKEN_WA'),
        'url' => env('WA_API_URL'),
        'cro_numbers' => env('NO_CRO'),
        'markom_number' => env('NO_MARKOM'),
        'bpr_number' => env('NO_BPR'),
        // Penerima notifikasi staf (K5), boleh beberapa nomor dipisah koma.
        'sales_number' => env('NO_SALES'),
        'sales_mokas_number' => env('NO_SALES_MOKAS'),
        'cs_number' => env('NO_CS'),
    ],

    'riwayat_service' => [
        'secret' => env('RIWAYAT_SERVICE_SECRET'),
        'url' => env('RIWAYAT_SERVICE_URL'),
        'sales_status_url' => env('GET_URL_SALES_STATUS'),
    ],

    'mokas_list' => [
        'secret' => env('RIWAYAT_SERVICE_SECRET'),
        'url' => env('GET_URL_MOKAS_LIST'),
    ],

];
