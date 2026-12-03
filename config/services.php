<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | POS XenPOS (backoffice.berkahjayabeverage.com): total transaksi rekap diambil dari sini.
    | Login memakai akun backoffice (disarankan akun Manager khusus, bukan Owner). Kosongkan email
    | untuk mematikan integrasi; rekap kembali diketik manual.
    */
    'xenpos' => [
        'base_url' => env('XENPOS_BASE_URL', 'https://backoffice.berkahjayabeverage.com'),
        'email' => env('XENPOS_EMAIL'),
        'password' => env('XENPOS_PASSWORD'),
        // ID bisnis bila akun punya lebih dari satu bisnis (halaman "Choose Business").
        'business_id' => env('XENPOS_BUSINESS_ID'),
        'timeout' => (int) env('XENPOS_TIMEOUT', 15),
        // Token login disimpan di cache selama sekian menit, lalu login ulang.
        'token_ttl_minutes' => (int) env('XENPOS_TOKEN_TTL_MINUTES', 360),
        // Shift POS dicocokkan ke shift outlet yang jam mulainya paling dekat, maksimal selisih sekian menit.
        'shift_match_minutes' => (int) env('XENPOS_SHIFT_MATCH_MINUTES', 120),
    ],

    /*
    | WhatsApp Cloud API resmi (Meta). Pengirim = nomor yang didaftarkan di Meta (Phone Number ID).
    | Pesan otomatis wajib memakai template yang sudah disetujui Meta. Kosongkan token untuk mematikan.
    */
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'template_lang' => env('WHATSAPP_TEMPLATE_LANG', 'id'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 15),
    ],

];
