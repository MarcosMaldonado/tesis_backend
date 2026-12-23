<?php

return [
    'twilio_trial' => [
        'enabled'=>(bool) env('TWILIO_WHATSAPP_ENABLED',false),
        'account_sid'=>env('TWILIO_ACCOUNT_SID'),
        'auth_token'=>env('TWILIO_AUTH_TOKEN'),
        'from'=>env('TWILIO_WHATSAPP_FROM'),
        'to'=>env('TWILIO_WHATSAPP_TEST_TO'),
        'content_sid'=>env('TWILIO_WHATSAPP_CONTENT_SID'),
        'consent'=>(bool) env('TWILIO_WHATSAPP_TEST_CONSENT',false),
        'events_enabled'=>(bool) env('TWILIO_WHATSAPP_EVENTS_ENABLED',false),
        'user_id'=>env('TWILIO_WHATSAPP_TEST_USER_ID'),
    ],
    'sendgrid' => [
        'enabled' => (bool) env('SENDGRID_ENABLED', false),
        'api_key' => env('SENDGRID_API_KEY'),
    ],
    'adamspay' => [
        'sandbox' => [
            'enabled' => (bool) env('ADAMSPAY_SANDBOX_ENABLED', false),
            'api_key' => env('ADAMSPAY_SANDBOX_API_KEY'),
            'app_secret' => env('ADAMSPAY_SANDBOX_APP_SECRET'),
            'app_id' => env('ADAMSPAY_SANDBOX_APP_ID', 'website'),
            'merchant_id' => env('ADAMSPAY_SANDBOX_MERCHANT_ID'),
            'environment' => env('ADAMSPAY_SANDBOX_ENVIRONMENT', 'test'),
            'currency' => env('ADAMSPAY_SANDBOX_CURRENCY'),
            'usd_pyg_rate' => env('ADAMSPAY_SANDBOX_USD_PYG_RATE'),
        ],
        'live_enabled' => (bool) env('ADAMSPAY_LIVE_ENABLED', false),
        'base_url' => env('ADAMSPAY_BASE_URL', 'https://staging.adamspay.com/api/v1'),
        'api_key' => env('ADAMSPAY_API_KEY'),
        'webhook_secret' => env('ADAMSPAY_WEBHOOK_SECRET'),
        'mock' => env('ADAMSPAY_MOCK', true),
    ],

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

];
