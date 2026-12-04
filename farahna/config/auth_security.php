<?php

return [
    'otp' => [
        'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
        'cooldown_seconds' => (int) env('OTP_COOLDOWN_SECONDS', 60),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'expose_dev_code' => (bool) env('OTP_EXPOSE_DEV_CODE', false),
    ],
];
