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

    'google' => [
        // Places API (New) key — used by `php artisan halls:import`.
        // Enable "Places API (New)" in Google Cloud and restrict the key.
        'places_key' => env('GOOGLE_PLACES_API_KEY'),
    ],

    // OTP delivery (App\Services\OtpSender). Local simulation logs only redacted metadata, never OTP codes.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),
        // Approved Meta "authentication" template used for one-time codes. Without it
        // codes go out as plain text, which Meta only delivers inside a 24h window.
        'otp_template' => env('WHATSAPP_OTP_TEMPLATE'),
        'otp_template_language' => env('WHATSAPP_OTP_TEMPLATE_LANGUAGE', 'en'),
    ],
    'sms' => [
        'key' => env('SMS_GATEWAY_KEY'),
        'url' => env('SMS_GATEWAY_URL'),
    ],

    // Claude (App\Services\Ai\AiClient). No key = every AI feature uses its
    // rule-based fallback. Key lives in the server env only.
    'anthropic' => [
        // Which AI answers the text features: anthropic (Claude) or gemini (free tier for testing).
        'provider' => env('AI_PROVIDER', 'anthropic'),
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('AI_MODEL', 'claude-opus-5-5'),
        'enabled' => env('AI_ENABLED', true),
        'timeout' => (float) env('AI_TIMEOUT', 45),
        'daily_limit_guest' => (int) env('AI_DAILY_LIMIT_GUEST', 30),
        'daily_limit_user' => (int) env('AI_DAILY_LIMIT_USER', 80),
        'daily_limit_vendor' => (int) env('AI_DAILY_LIMIT_VENDOR', 60),
        // USD per 1M tokens, for the usage log's cost estimate.
        'price_input' => (float) env('AI_PRICE_INPUT', 4.0),
        'price_output' => (float) env('AI_PRICE_OUTPUT', 20.0),
    ],

    // Google Gemini, used when AI_PROVIDER=gemini. Quotas and AI_ENABLED above still apply.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // Free-tier models; when one is busy (503) or slow, the next is tried.
        'model' => env('GEMINI_MODEL', 'gemini-4-hydrogen'),
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-3.5-flash-lite,gemini-3.8-flash'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 25),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models'),
        'price_input' => (float) env('GEMINI_PRICE_INPUT', 0),
        'price_output' => (float) env('GEMINI_PRICE_OUTPUT', 0),
    ],

    // Dress virtual try-on (FASHN v1.6 on fal.ai). No key = feature hidden.
    'fal' => [
        // Off until the fal account has credit; the key alone does not turn it on.
        'tryon_enabled' => (bool) env('TRYON_ENABLED', false),
        'key' => env('FAL_KEY'),
        'tryon_endpoint' => env('FAL_TRYON_ENDPOINT', 'https://fal.run/fal-ai/fashn/tryon/v1.6'),
        'tryon_daily_limit' => (int) env('TRYON_DAILY_LIMIT', 3),
        'tryon_timeout' => (int) env('TRYON_TIMEOUT', 50),
        'tryon_cost_usd' => (float) env('TRYON_COST_USD', 0.075),
    ],

    // Paymob Accept (App\Services\PaymentService). Blank = test mode.
    'paymob' => [
        'api_key' => env('PAYMOB_API_KEY'),
        'integration_id' => env('PAYMOB_INTEGRATION_ID'),
        'iframe_id' => env('PAYMOB_IFRAME_ID'),
        'hmac' => env('PAYMOB_HMAC'),
        'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
        'refund_path' => env('PAYMOB_REFUND_PATH', '/api/acceptance/void_refund/refund'),
    ],

];
