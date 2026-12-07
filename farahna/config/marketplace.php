<?php

return [
    'launch_city_slug' => env('MARKETPLACE_CITY', 'mansoura'),
    'launch_city_name' => 'Mansoura',
    // Turn on at launch to hide the demo listings (vendors.is_sample) from the public site.
    'hide_sample_vendors' => (bool) env('HIDE_SAMPLE_VENDORS', false),
    // How many photos a vendor may attach to a sign-up application.
    'application_media_limit' => (int) env('VENDOR_APPLICATION_MEDIA_LIMIT', 12),
    'currency' => env('MARKETPLACE_CURRENCY', 'EGP'),
    'default_deposit_percent' => (float) env('MARKETPLACE_DEPOSIT_PERCENT', 20),
    'hold_minutes' => (int) env('MARKETPLACE_HOLD_MINUTES', env('BOOKING_HOLD_MINUTES', 20)),
    'promotion_daily_price' => (float) env('MARKETPLACE_PROMOTION_DAILY_PRICE', 150),
    'cancellation_policy' => [
        'version' => 'mansoura-mvp-2026-08',
        'currency' => 'EGP',
        'cooling_off_hours' => 24,
        'tiers' => [
            ['minimum_days_before_event' => 30, 'refund_percent' => 75],
            ['minimum_days_before_event' => 14, 'refund_percent' => 50],
            ['minimum_days_before_event' => 0, 'refund_percent' => 0],
        ],
        'dispute_window_days_after_event' => 3,
        // Funds cannot leave protection before this same post-event window closes.
        'payout_delay_days_after_event' => 3,
    ],
];
