<?php

use App\Models\AvailabilityHold;
use App\Models\PromotedListing;
use App\Services\OutboxRelay;
use App\Services\SubscriptionBillingService;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(OutboxRelay::class)->relay())
    ->name('relay-transactional-outbox')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::call(fn () => AvailabilityHold::query()
    ->where('status', 'active')
    ->where('expires_at', '<=', now())
    ->update(['status' => 'expired']))
    ->name('expire-availability-holds')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::call(fn () => PromotedListing::query()
    ->where('status', 'active')
    ->where('ends_at', '<=', now())
    ->update(['status' => 'completed']))
    ->name('complete-expired-promotions')
    ->hourly()
    ->withoutOverlapping();

// Expiry must revoke every paid entitlement and restore the Starter agreement
// in the same vendor-scoped transaction; a bulk status update leaves stale
// commission and credit state behind.
Schedule::call(fn () => app(SubscriptionBillingService::class)->expireDueSubscriptions())
    ->name('expire-marketplace-subscriptions')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->withoutOverlapping();

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
