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
    public function createVersion(Inquiry $inquiry, User $author, array $data): QuoteVersion
    {
        abort_unless($author->role === 'admin' || $inquiry->vendor->user_id === $author->id, 404);

        return DB::transaction(function () use ($inquiry, $author, $data) {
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
            if ($package && $package->vendor_id !== $inquiry->vendor_id) {
                throw ValidationException::withMessages(['package_id' => ['The package does not belong to this vendor.']]);
            }

            $version = $quote->latest_version + 1;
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
                'guest_count' => $data['guest_count'] ?? null,
                'total_amount' => number_format((float) $data['total_amount'], 2, '.', ''),
                'deposit_amount' => number_format((float) $data['deposit_amount'], 2, '.', ''),
                'currency' => strtoupper($data['currency'] ?? config('marketplace.currency')),
                'terms_snapshot' => $terms,
            ];

            $quoteVersion = QuoteVersion::create([
                ...$canonical,
                'created_by' => $author->id,
                'payload_hash' => hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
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
        return DB::transaction(function () use ($version, $customer) {
            $version = QuoteVersion::query()->with('quote.inquiry')->lockForUpdate()->findOrFail($version->id);
            $quote = Quote::query()->lockForUpdate()->findOrFail($version->quote_id);

            abort_unless($quote->customer_id === $customer->id, 404);
            if ($quote->latest_version !== $version->version || $quote->status !== 'sent') {
                throw ValidationException::withMessages(['quote' => ['Only the latest sent quote can be accepted.']]);
            }
            if ($version->valid_until->isPast()) {
                $quote->update(['status' => 'expired']);
                throw ValidationException::withMessages(['quote' => ['This quote has expired.']]);
            }

            // A stable parent-row lock serializes all scheduling decisions for this vendor,
            // including the first hold where no slot row exists yet.
            Vendor::query()->lockForUpdate()->findOrFail($quote->vendor_id);
            $this->expireStaleHolds($quote->vendor_id, $version->event_date->toDateString());

            $conflictingHold = AvailabilityHold::query()->live()
                ->where('vendor_id', $quote->vendor_id)
                ->whereDate('event_date', $version->event_date)
                ->where(fn ($q) => $q->where('time_slot', $version->time_slot)
                    ->orWhere('time_slot', 'full_day')
                    ->when($version->time_slot === 'full_day', fn ($q) => $q->orWhereIn('time_slot', ['daytime', 'evening'])))
                // A locking read bypasses a stale REPEATABLE READ snapshot after
                // waiting on the vendor row and sees the winning transaction's hold.
                ->lockForUpdate()
                ->first();

            $conflictingBooking = Booking::query()
                ->where('vendor_id', $quote->vendor_id)
                ->whereDate('event_date', $version->event_date)
                ->whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
                ->where(fn ($q) => $q->where('time_slot', $version->time_slot)
                    ->orWhere('time_slot', 'full_day')
                    ->when($version->time_slot === 'full_day', fn ($q) => $q->orWhereIn('time_slot', ['daytime', 'evening'])))
                ->lockForUpdate()
                ->first();

            if ($conflictingHold || $conflictingBooking) {
                throw ValidationException::withMessages(['availability' => ['This resource is no longer available for that date and time.']]);
            }

            $hold = AvailabilityHold::create([
                'public_id' => (string) Str::uuid(), 'vendor_id' => $quote->vendor_id,
                'quote_version_id' => $version->id, 'customer_id' => $customer->id,
                'event_date' => $version->event_date, 'time_slot' => $version->time_slot,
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
                'event_type' => $quote->inquiry->event_type, 'event_date' => $version->event_date,
                'time_slot' => $version->time_slot, 'guest_count' => $version->guest_count,
                'total_amount' => $version->total_amount, 'deposit_amount' => $version->deposit_amount,
                'currency' => $version->currency, 'status' => 'pending', 'payment_status' => 'unpaid',
                'terms_snapshot' => $snapshot,
                'cancellation_policy_snapshot' => config('marketplace.cancellation_policy'),
                'snapshot_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'vendor_agreed_at' => $version->sent_at,
                'customer_agreed_at' => now(),
            ]);
            $version->update(['accepted_at' => now(), 'accepted_by' => $customer->id]);
            $quote->update(['status' => 'accepted']);
            $quote->inquiry->update(['status' => 'accepted']);

            return $booking->fresh(['availabilityHold', 'quoteVersion']);
        }, 3);
    }

    private function expireStaleHolds(int $vendorId, string $date): void
    {
        AvailabilityHold::query()->where('vendor_id', $vendorId)->whereDate('event_date', $date)
            ->where('status', 'active')->where('expires_at', '<=', now())->update(['status' => 'expired']);
    }

    private function bookingReference(): string
    {
        do {
            $reference = 'BKG-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
        } while (Booking::where('reference', $reference)->exists());

        return $reference;
    }
}
