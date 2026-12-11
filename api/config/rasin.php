<?php

return [
    'admin_email' => env('ADMIN_EMAIL', ''),
    'admin_password' => env('ADMIN_PASSWORD', ''),
    'categorizer' => env('RASIN_CATEGORIZER', 'rule'),
    'daily_digest' => [
        'enabled' => env('RASIN_DAILY_DIGEST_ENABLED', false),
        'default_timezone' => env('RASIN_DAILY_DIGEST_TIMEZONE', 'UTC'),
    ],
    'sms' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'verify_service_sid' => env('TWILIO_VERIFY_SERVICE_SID'),
    ],
    'plaid' => [
        'client_id' => env('PLAID_CLIENT_ID'),
        'secret' => env('PLAID_SANDBOX_SECRET'),
        'webhook_url' => env('PLAID_WEBHOOK_URL'),
    ],
    'stripe' => [
        'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'price_id' => env('STRIPE_PRICE_ID'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],
];
