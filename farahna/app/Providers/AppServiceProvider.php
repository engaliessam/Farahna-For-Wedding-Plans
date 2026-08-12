<?php

namespace App\Providers;

use App\Models\Booking;
use App\Observers\BookingObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Commission & ROI engine — attributes revenue and flips the ROI
        // threshold as bookings are created and completed.
        Booking::observe(BookingObserver::class);
    }
}
