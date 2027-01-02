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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'payment' => [
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
    ],

    'duitku' => [
        'enabled' => env('DUITKU_ENABLED', false),
        'merchant_code' => env('DUITKU_MERCHANT_CODE'),
        'api_key' => env('DUITKU_API_KEY'),
        'environment' => env('DUITKU_ENVIRONMENT', 'sandbox'),
        'callback_url' => env('DUITKU_CALLBACK_URL'),
        'return_url' => env('DUITKU_RETURN_URL'),
        'payment_methods' => array_values(array_filter(array_map(
            'trim',
            explode(',', env('DUITKU_PAYMENT_METHODS', '')),
        ))),
    ],

    'midtrans' => [
        'enabled' => env('MIDTRANS_ENABLED', false),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'environment' => env('MIDTRANS_ENVIRONMENT', 'sandbox'),
        'callback_url' => env('MIDTRANS_CALLBACK_URL'),
        'return_url' => env('MIDTRANS_RETURN_URL'),
    ],

    'store' => [
        'shipping_options' => [
            'regular' => [
                'name' => 'Reguler',
                'eta' => '3–5 hari kerja',
                'cost' => (int) env('STORE_SHIPPING_REGULAR_COST', 15000),
            ],
            'express' => [
                'name' => 'Express',
                'eta' => '1–2 hari kerja',
                'cost' => (int) env('STORE_SHIPPING_EXPRESS_COST', 30000),
            ],
            'pickup_branch' => [
                'name' => 'Ambil di Kantor/Cabang',
                'eta' => 'Siap diambil setelah dikonfirmasi',
                'cost' => 0,
            ],
        ],
    ],

];
