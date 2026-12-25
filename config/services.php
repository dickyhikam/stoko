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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'payments' => [
        // Tombol "Tandai Sudah Bayar" (paket aktif tanpa uang masuk). Di produksi selalu mati, apa pun isi .env
        'demo_enabled' => env('APP_ENV', 'production') !== 'production' && env('PAYMENT_DEMO_ENABLED', true),
    ],

    // Nomor WhatsApp bantuan Tosellba (mis. 0812xxxx). Kosong = tombol bantuan WA tidak tampil.
    'support' => [
        'whatsapp' => env('SUPPORT_WHATSAPP'),
        // Janji waktu balas yang ditampilkan di halaman Bantuan. Kosong = tidak ditampilkan.
        'response_promise' => env('SUPPORT_RESPONSE_PROMISE', 'Kami balas paling lambat 1 hari kerja.'),
    ],

    // Duitku POP: halaman bayar Duitku + callback. Diutamakan kalau aktif bersamaan dengan Midtrans.
    'duitku' => [
        'enabled'       => env('DUITKU_ENABLED', false),
        'merchant_code' => env('DUITKU_MERCHANT_CODE'),
        'api_key'       => env('DUITKU_API_KEY'),
        'sandbox'       => env('DUITKU_SANDBOX', true),
        // Kode metode bayar tunggal, mis. SP (QRIS ShopeePay) / NQ (QRIS Nobu). Kosong = pembeli memilih sendiri.
        'payment_method' => env('DUITKU_PAYMENT_METHOD'),
    ],

    // QiosPay: QRIS dinamis (nominal + kode unik) + callback bertanda tangan. Diutamakan kalau aktif.
    // Kunci & secret dari dashboard QiosPay › Toko & API Key. Kunci test (qp_test_…) memakai secret whsec_test_….
    'qiospay' => [
        'enabled'        => env('QIOSPAY_ENABLED', false),
        'api_key'        => env('QIOSPAY_API_KEY'),
        'webhook_secret' => env('QIOSPAY_WEBHOOK_SECRET'),
        'base_url'       => env('QIOSPAY_BASE_URL', 'https://my.qiospay.com'),
    ],

    'midtrans' => [
        'enabled'       => env('MIDTRANS_ENABLED', false),
        'server_key'    => env('MIDTRANS_SERVER_KEY'),
        'client_key'    => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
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


    // Google AdSense untuk slot iklan toko Paket Gratis. Kosong = hanya iklan sendiri.
    // Slot ID dibuat per unit iklan di dashboard AdSense (tipe "Display", responsif).
    'adsense' => [
        'client' => env('ADSENSE_CLIENT'), // ca-pub-xxxxxxxxxxxxxxxx
        'slots'  => [
            'dashboard' => env('ADSENSE_SLOT_DASHBOARD'),
            'reports'   => env('ADSENSE_SLOT_REPORTS'),
            'more'      => env('ADSENSE_SLOT_MORE'),
        ],
    ],

];
