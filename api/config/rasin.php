<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
    'admin_email' => env('ADMIN_EMAIL', ''),
    'admin_password' => env('ADMIN_PASSWORD', ''),
    'categorizer' => env('RASIN_CATEGORIZER', 'rule'),
    'assistant' => env('RASIN_ASSISTANT', 'demo'),
    'gemini' => [
        'api_key' => env('APP_ENV') === 'testing' ? null : env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL'),
    ],
    'daily_digest' => [
        'enabled' => env('RASIN_DAILY_DIGEST_ENABLED', false),
        'default_timezone' => env('RASIN_DAILY_DIGEST_TIMEZONE', 'UTC'),
    ],
    'sms' => [
        'provider' => env('RASIN_SMS_PROVIDER', 'twilio'),
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'verify_service_sid' => env('TWILIO_VERIFY_SERVICE_SID'),
        'infobip' => [
            'base_url' => env('INFOBIP_BASE_URL'),
            'api_key' => env('INFOBIP_API_KEY'),
            'application_id' => env('INFOBIP_2FA_APPLICATION_ID'),
            'message_id' => env('INFOBIP_2FA_MESSAGE_ID'),
            'sender' => env('INFOBIP_SMS_SENDER'),
        ],
    ],
    'plaid' => [
        'base_url' => 'https://sandbox.plaid.com',
        'client_id' => env('PLAID_CLIENT_ID'),
        'secret' => env('PLAID_SANDBOX_SECRET'),
        'catch_up' => env('RASIN_PLAID_CATCH_UP', false),
        'webhook_url' => env('PLAID_WEBHOOK_URL'),
    ],
    'stripe' => [
        'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'prices' => [
            'monthly' => env('STRIPE_MONTHLY_PRICE_ID'),
            'yearly' => env('STRIPE_YEARLY_PRICE_ID'),
            'legacy' => env('STRIPE_PRICE_ID'),
        ],
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],
];
