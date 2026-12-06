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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MikroTik RouterOS API
    |--------------------------------------------------------------------------
    | Batas waktu koneksi ke perangkat. Nilai kecil membuat halaman impor
    | gagal cepat saat router tidak dapat dijangkau, bukan menggantung.
    */

    'mikrotik' => [
        'timeout' => (int) env('MIKROTIK_TIMEOUT', 5),
        'socket_timeout' => (int) env('MIKROTIK_SOCKET_TIMEOUT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway (Midtrans / Xendit)
    |--------------------------------------------------------------------------
    | `default` menentukan provider yang dipakai bila mitra tidak mengatur
    | `settings.payment_provider`. Kredensial diisi lewat .env.
    |
    | Webhook:
    |   - Midtrans : https://<domain>/api/webhooks/midtrans
    |   - Xendit   : https://<domain>/api/webhooks/xendit
    */

    'payments' => [
        'default' => env('PAYMENT_GATEWAY', 'midtrans'),
        'timeout' => (int) env('PAYMENT_GATEWAY_TIMEOUT', 15),

        'midtrans' => [
            'server_key' => env('MIDTRANS_SERVER_KEY', ''),
            'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
            'production' => (bool) env('MIDTRANS_PRODUCTION', false),
        ],

        'xendit' => [
            'secret_key' => env('XENDIT_SECRET_KEY', ''),
            'callback_token' => env('XENDIT_CALLBACK_TOKEN', ''),
            'production' => (bool) env('XENDIT_PRODUCTION', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Gateway (Baileys — gateway.billnesia.com)
    |--------------------------------------------------------------------------
    | Satu gateway melayani banyak perangkat (`device_id`), satu per mitra.
    | Super Admin hanya perlu mengisi base URL; admin mitra cukup scan QR.
    |
    | Endpoint yang dipakai (lihat server.js):
    |   GET  {base}/health
    |   GET  {base}/qr/{deviceId}?force=true
    |   GET  {base}/status/{deviceId}
    |   POST {base}/send              {device_id, nomor_penerima, pesan, api_key}
    |   POST {base}/disconnect/{deviceId}
    */

    'whatsapp' => [
        'base_url' => env('WHATSAPP_GATEWAY_URL', 'https://gateway.billnesia.com'),
        'api_key' => env('WHATSAPP_GATEWAY_KEY'),
        'country_code' => env('WHATSAPP_COUNTRY_CODE', '62'),
        'timeout' => (int) env('WHATSAPP_GATEWAY_TIMEOUT', 20),
    ],

];
