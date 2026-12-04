<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\MarketplaceActivity;

class ActivityNotifier
{
    public function user(?User $user, string $kind, string $title, string $body, ?string $actionUrl = null, ?string $resourceType = null, int|string|null $resourceId = null, array $meta = [], string $classification = 'transactional', ?string $dedupeKey = null): void
    {
        $user?->notify(new MarketplaceActivity($kind, $title, $body, $actionUrl, $resourceType, $resourceId, $meta, $classification, $dedupeKey));
    }

    public function bookingParties(Booking $booking, string $kind, string $title, string $body, ?int $exceptUserId = null, array $meta = [], string $classification = 'transactional', ?string $dedupeKey = null): void
    {
        $booking->loadMissing(['user', 'vendor.user']);
        foreach ([$booking->user, $booking->vendor?->user] as $user) {
            if ($user && $user->id !== $exceptUserId) {
                $this->user($user, $kind, $title, $body, $this->dashboardUrl($user, 'bookings'), 'booking', $booking->id, $meta, $classification, $dedupeKey ? $dedupeKey.':user:'.$user->id : null);
            }
        }
    }

    public function admins(string $kind, string $title, string $body, ?string $actionUrl = null, ?string $resourceType = null, int|string|null $resourceId = null, string $classification = 'transactional', ?string $dedupeKey = null): void
    {
        $this->capability('support.manage', $kind, $title, $body, $actionUrl, $resourceType, $resourceId, adminsOnly: true, classification: $classification, dedupeKey: $dedupeKey);
    }

    public function capability(
        string $capability,
        string $kind,
        string $title,
        string $body,
        ?string $actionUrl = null,
        ?string $resourceType = null,
        int|string|null $resourceId = null,
        bool $adminsOnly = false,
        string $classification = 'transactional',
        ?string $dedupeKey = null,
    ): void {
        User::query()
            ->where('status', 'active')
            ->when($adminsOnly, fn ($query) => $query->where('role', 'admin'))
            ->when(! $adminsOnly, fn ($query) => $query->where(fn ($eligible) => $eligible
                ->where('role', 'admin')
                ->orWhereNotNull('capabilities')))
            ->eachById(function (User $user) use ($capability, $kind, $title, $body, $actionUrl, $resourceType, $resourceId, $classification, $dedupeKey) {
                if ($user->hasCapability($capability)) {
                    $this->user($user, $kind, $title, $body, $actionUrl, $resourceType, $resourceId, [], $classification, $dedupeKey ? $dedupeKey.':user:'.$user->id : null);
                }
            });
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
