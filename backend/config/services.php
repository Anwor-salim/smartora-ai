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

    'meta_instagram' => [
        'app_id' => env('META_INSTAGRAM_APP_ID'),
        'app_secret' => env('META_INSTAGRAM_APP_SECRET'),
        'config_id' => env('META_INSTAGRAM_CONFIG_ID'),
        'verify_token' => env('META_INSTAGRAM_VERIFY_TOKEN', 'smartora_ig_global_2026'),
    ],

    'sendpulse' => [
        'client_id' => env('SENDPULSE_CLIENT_ID'),
        'client_secret' => env('SENDPULSE_CLIENT_SECRET'),
        'webhook_secret' => env('SENDPULSE_WEBHOOK_SECRET'),
    ],

    'fixer_bridge' => [
        'url' => rtrim((string) env('FIXER_BRIDGE_URL', ''), '/'),
        'secret' => (string) env('FIXER_BRIDGE_SECRET', ''),
        'callback_base_url' => rtrim((string) env('FIXER_CALLBACK_BASE_URL', env('APP_URL', 'https://smartora.orderssoft.com')), '/'),
    ],

];
