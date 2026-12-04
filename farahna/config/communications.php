<?php

return [
    'notification_preferences' => [
        'email' => true,
        'whatsapp' => true,
        'sms' => false,
    ],

    'outbox' => [
        'batch_size' => (int) env('OUTBOX_BATCH_SIZE', 50),
        'lease_seconds' => (int) env('OUTBOX_LEASE_SECONDS', 120),
        'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 8),
        'auto_relay' => env('OUTBOX_AUTO_RELAY', true),
    ],

    'rate_limits' => [
        'chat_send' => ['user' => 30, 'object' => 120],
        'chat_open' => ['user' => 10, 'object' => 60],
        'chat_read' => ['user' => 120, 'object' => 300],
        'support_create' => ['user' => 6, 'object' => 20],
        'support_comment' => ['user' => 20, 'object' => 60],
        'support_update' => ['user' => 30, 'object' => 90],
        'contact_reveal' => ['user' => 10, 'object' => 60],
        'claim_otp' => ['user' => 3, 'object' => 5],
        'claim_verify' => ['user' => 10, 'object' => 20],
    ],
];
