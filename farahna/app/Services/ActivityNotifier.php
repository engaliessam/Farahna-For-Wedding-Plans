<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\MarketplaceActivity;

class ActivityNotifier
{
    public function user(?User $user, string $kind, string $title, string $body, ?string $actionUrl = null, ?string $resourceType = null, int|string|null $resourceId = null, array $meta = []): void
    {
        $user?->notify(new MarketplaceActivity($kind, $title, $body, $actionUrl, $resourceType, $resourceId, $meta));
    }

    public function bookingParties(Booking $booking, string $kind, string $title, string $body, ?int $exceptUserId = null, array $meta = []): void
    {
        $booking->loadMissing(['user', 'vendor.user']);
        foreach ([$booking->user, $booking->vendor?->user] as $user) {
            if ($user && $user->id !== $exceptUserId) {
                $this->user($user, $kind, $title, $body, $this->dashboardUrl($user, 'bookings'), 'booking', $booking->id, $meta);
            }
        }
    }

    public function admins(string $kind, string $title, string $body, ?string $actionUrl = null, ?string $resourceType = null, int|string|null $resourceId = null): void
    {
        User::query()->where('role', 'admin')->where('status', 'active')->eachById(
            fn (User $admin) => $this->user($admin, $kind, $title, $body, $actionUrl, $resourceType, $resourceId)
        );
    }

    public function dashboardUrl(User $user, string $section): string
    {
        $base = match ($user->role) {
            'vendor' => '/dashboard',
            'admin', 'pr_agent' => '/admin',
            default => '/account',
        };

        return $base.'?section='.$section;
    }
}
