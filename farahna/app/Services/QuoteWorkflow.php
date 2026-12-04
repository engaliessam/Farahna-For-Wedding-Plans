<?php

namespace App\Services;

use App\Models\AvailabilityHold;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class QuoteWorkflow
{
    public function __construct(private readonly VendorCalendar $calendar) {}

    public function createVersion(Inquiry $inquiry, User $author, array $data): QuoteVersion
    {
        return DB::transaction(function () use ($inquiry, $author, $data) {
            // Lock the stable parent before looking for the one-to-one quote. This
            // also serializes the very first version, when no quote row exists yet.
            $inquiry = Inquiry::query()->with('vendor')->lockForUpdate()->findOrFail($inquiry->id);
            abort_unless($author->role === 'admin' || $inquiry->vendor->user_id === $author->id, 404);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($inquiry->vendor_id);
            $this->assertVendorCanTransact($vendor);

            $quote = Quote::query()->where('inquiry_id', $inquiry->id)->lockForUpdate()->first();
            $quote ??= Quote::create([
                'inquiry_id' => $inquiry->id,
                'vendor_id' => $inquiry->vendor_id,
                'customer_id' => $inquiry->user_id,
            ]);

            if ($quote->status === 'accepted') {
                throw ValidationException::withMessages(['quote' => ['An accepted quote cannot be changed.']]);
            }

            $package = empty($data['package_id']) ? null : Package::findOrFail($data['package_id']);
            if ($package && ($package->vendor_id !== $inquiry->vendor_id || ! $package->is_active)) {
                throw ValidationException::withMessages(['package_id' => ['The package is not an active package for this vendor.']]);
            }

            $version = $quote->latest_version + 1;
            [$startsAt, $endsAt] = $this->calendar->normalizeInterval(
                $data['time_slot'],
                $data['starts_at'] ?? null,
                $data['ends_at'] ?? null,
            );
            $terms = [
                'package' => $package ? [
                    'id' => $package->id, 'name' => $package->name, 'description' => $package->description,
                    'price_type' => $package->price_type, 'inclusions' => $package->inclusions,
                    'capacity_included' => $package->capacity_included, 'duration_hours' => $package->duration_hours,
                ] : null,
                'commercial_terms' => $data['terms'] ?? [],
                'platform_cancellation_policy' => config('marketplace.cancellation_policy'),
            ];
            $canonical = [
                'quote_id' => $quote->id, 'version' => $version, 'package_id' => $package?->id,
                'event_date' => $data['event_date'], 'time_slot' => $data['time_slot'],
                'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'guest_count' => $data['guest_count'] ?? null,
                'total_amount' => number_format((float) $data['total_amount'], 2, '.', ''),
                'deposit_amount' => number_format((float) $data['deposit_amount'], 2, '.', ''),
                'currency' => strtoupper($data['currency'] ?? config('marketplace.currency')),
                'terms_snapshot' => $terms,
            ];

            $quoteVersion = QuoteVersion::create([
                ...$canonical,
                'created_by' => $author->id,
                'payload_hash' => hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
                'valid_until' => $data['valid_until'],
                'sent_at' => now(),
            ]);
            $quote->update(['latest_version' => $version, 'status' => 'sent']);
            $inquiry->update(['status' => 'quoted']);

            return $quoteVersion->fresh();
        }, 3);
    }

    public function accept(QuoteVersion $version, User $customer): Booking
    {
        $expired = false;
        $booking = DB::transaction(function () use ($version, $customer, &$expired) {
            // Follow the same parent-to-child lock order used by createVersion so a
            // simultaneous quote update and acceptance cannot deadlock each other.
            $quoteId = QuoteVersion::query()->whereKey($version->id)->value('quote_id');
            abort_if($quoteId === null, 404);
            $inquiryId = Quote::query()->whereKey($quoteId)->value('inquiry_id');
            abort_if($inquiryId === null, 404);

            $inquiry = Inquiry::query()->lockForUpdate()->findOrFail($inquiryId);
            $quote = Quote::query()->lockForUpdate()->findOrFail($quoteId);
            $version = QuoteVersion::query()->lockForUpdate()->findOrFail($version->id);
            [$startsAt, $endsAt] = $this->calendar->normalizeInterval(
                $version->time_slot,
                $version->starts_at,
                $version->ends_at,
            );

            abort_unless($quote->customer_id === $customer->id, 404);

            $existingBookingId = Booking::query()->where('quote_version_id', $version->id)->value('id');
            if ($existingBookingId) {
                $vendor = Vendor::query()->lockForUpdate()->findOrFail($quote->vendor_id);
                $existingBooking = Booking::query()->lockForUpdate()->findOrFail($existingBookingId);
                $hold = $existingBooking->availability_hold_id
                    ? AvailabilityHold::query()->lockForUpdate()->find($existingBooking->availability_hold_id)
                    : null;

                // An immediate retry is a pure read. If the unpaid hold expired,
                // safely renew that same booking instead of creating a duplicate or
                // leaving the customer in a permanent accepted-but-unpayable state.
                if ($existingBooking->status === 'pending'
                    && $existingBooking->payment_status === 'unpaid'
                    && $hold
                    && ! ($hold->status === 'active' && $hold->expires_at->isFuture())) {
                    $this->assertVendorCanTransact($vendor);
                    $this->expireStaleHolds($quote->vendor_id, $version->event_date->toDateString());
                    // expireStaleHolds uses a bulk update, so refresh the locked
                    // model before reactivating it or Eloquent may treat the
                    // unchanged in-memory `active` value as not dirty.
                    $hold->refresh();
                    if ($this->hasInventoryConflict(
                        $quote->vendor_id,
                        $version->event_date->toDateString(),
                        $version->time_slot,
                        $existingBooking->id,
                        $hold->id,
                        $startsAt,
                        $endsAt,
                    )) {
                        throw ValidationException::withMessages(['availability' => ['This resource is no longer available for that date and time.']]);
                    }
                    $hold->update([
                        'status' => 'active',
                        'expires_at' => now()->addMinutes(config('marketplace.hold_minutes')),
                        'converted_at' => null,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                    ]);
                }

                return $existingBooking->load(['availabilityHold', 'quoteVersion']);
            }

            if ($quote->latest_version !== $version->version || $quote->status !== 'sent') {
                throw ValidationException::withMessages(['quote' => ['Only the latest sent quote can be accepted.']]);
            }
            if ($version->valid_until->isPast()) {
                $quote->update(['status' => 'expired']);
                $expired = true;

                return null;
            }

            // A stable parent-row lock serializes all scheduling decisions for this vendor,
            // including the first hold where no slot row exists yet.
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($quote->vendor_id);
            $this->assertVendorCanTransact($vendor);
            $this->expireStaleHolds($quote->vendor_id, $version->event_date->toDateString());

            if ($this->hasInventoryConflict(
                $quote->vendor_id,
                $version->event_date->toDateString(),
                $version->time_slot,
                null,
                null,
                $startsAt,
                $endsAt,
            )) {
                throw ValidationException::withMessages(['availability' => ['This resource is no longer available for that date and time.']]);
            }

            $hold = AvailabilityHold::create([
                'public_id' => (string) Str::uuid(), 'vendor_id' => $quote->vendor_id,
                'quote_version_id' => $version->id, 'customer_id' => $customer->id,
                'event_date' => $version->event_date, 'time_slot' => $version->time_slot,
                'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'expires_at' => now()->addMinutes(config('marketplace.hold_minutes')),
            ]);
            $snapshot = [
                'quote_payload_hash' => $version->payload_hash, 'quote_version' => $version->version,
                'terms' => $version->terms_snapshot,
            ];
            $booking = Booking::create([
                'reference' => $this->bookingReference(), 'inquiry_id' => $quote->inquiry_id,
                'quote_version_id' => $version->id, 'availability_hold_id' => $hold->id,
                'user_id' => $customer->id, 'vendor_id' => $quote->vendor_id, 'package_id' => $version->package_id,
                'event_type' => $inquiry->event_type, 'event_date' => $version->event_date,
                'time_slot' => $version->time_slot, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'guest_count' => $version->guest_count,
                'total_amount' => $version->total_amount, 'deposit_amount' => $version->deposit_amount,
                'currency' => $version->currency, 'status' => 'pending', 'payment_status' => 'unpaid',
                'terms_snapshot' => $snapshot,
                'cancellation_policy_snapshot' => config('marketplace.cancellation_policy'),
                'snapshot_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
                'vendor_agreed_at' => $version->sent_at,
                'customer_agreed_at' => now(),
            ]);
            $version->update(['accepted_at' => now(), 'accepted_by' => $customer->id]);
            $quote->update(['status' => 'accepted']);
            $inquiry->update(['status' => 'accepted']);

            $createdBooking = $booking->fresh(['availabilityHold', 'quoteVersion']);
            $createdBooking->wasRecentlyCreated = true;

            return $createdBooking;
        }, 3);

        if ($expired) {
            throw ValidationException::withMessages(['quote' => ['This quote has expired.']]);
        }

        return $booking;
    }

    private function expireStaleHolds(int $vendorId, string $date): void
    {
        AvailabilityHold::query()->where('vendor_id', $vendorId)->whereDate('event_date', $date)
            ->where('status', 'active')->where('expires_at', '<=', now())->update(['status' => 'expired']);
    }

    private function hasInventoryConflict(
        int $vendorId,
        string $date,
        string $timeSlot,
        ?int $exceptBookingId = null,
        ?int $exceptHoldId = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): bool {
        if ($this->calendar->operationalConflict(
            $vendorId,
            $date,
            $timeSlot,
            null,
            $exceptBookingId,
            $exceptHoldId,
            $startsAt,
            $endsAt,
        )) {
            return true;
        }

        $conflictingHold = AvailabilityHold::query()->live()
            ->where('vendor_id', $vendorId)
            ->whereDate('event_date', $date)
            ->when($exceptHoldId, fn ($query) => $query->whereKeyNot($exceptHoldId))
            ->where(fn ($query) => $this->calendar->overlap($query, $timeSlot, $startsAt, $endsAt))
            // A locking read bypasses a stale REPEATABLE READ snapshot after
            // waiting on the vendor row and sees the winning transaction's hold.
            ->lockForUpdate()
            ->first();

        $conflictingBooking = Booking::query()
            ->where('vendor_id', $vendorId)
            ->whereDate('event_date', $date)
            ->when($exceptBookingId, fn ($query) => $query->whereKeyNot($exceptBookingId))
            ->whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
            ->where(fn ($query) => $this->calendar->overlap($query, $timeSlot, $startsAt, $endsAt))
            ->lockForUpdate()
            ->first();

        return $conflictingHold !== null || $conflictingBooking !== null;
    }

    private function bookingReference(): string
    {
        return 'BKG-'.strtoupper(Str::random(16));
    }

    private function assertVendorCanTransact(Vendor $vendor): void
    {
        abort_unless($vendor->status === 'active', 409, 'This vendor is not currently accepting marketplace transactions.');
    }
}
