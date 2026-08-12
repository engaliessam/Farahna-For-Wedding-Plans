<?php

use App\Models\AvailabilityHold;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => AvailabilityHold::query()
    ->where('status', 'active')
    ->where('expires_at', '<=', now())
    ->update(['status' => 'expired']))
    ->name('expire-availability-holds')
    ->everyMinute()
    ->withoutOverlapping();

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
