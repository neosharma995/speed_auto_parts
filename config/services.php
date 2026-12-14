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

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency' => env('STRIPE_CURRENCY', 'aed'),
    ],

    'abs' => [
        'env' => env('ABS_API_ENV', 'dev'),
        'token' => env('ABS_API_TOKEN', env('ABS_API_TOEKN')),
        'dev_url' => env('ABS_API_DEV_URL', 'https://api.abs-bv.com/v2-dev'),
        'prod_url' => env('ABS_API_PROD_URL', 'https://api.abs-bv.com/v2'),
        'language' => env('ABS_API_LANGUAGE', 'en'),
        'default_address_id' => env('ABS_API_DEFAULT_ADDRESS_ID'),
        'timeout' => (int) env('ABS_API_TIMEOUT', 20),
    ],

];
