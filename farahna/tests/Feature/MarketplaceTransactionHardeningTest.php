<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\FinancialLedgerTransaction;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Quote;
use App\Models\ReviewEligibility;
use App\Models\User;
use App\Models\Vendor;
use App\Services\MarketplaceBilling;
use App\Services\QuoteWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MarketplaceTransactionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_inquiry_requires_a_discoverable_vendor_and_its_active_package_then_replays_safely(): void
    {
        [$owner, $customer, $vendor, $package, $areaId, $categoryId] = $this->marketplaceFixture();
        $otherOwner = User::create(['name' => 'Other vendor', 'email' => 'other-vendor@hardening.test', 'role' => 'vendor']);
        $otherVendor = Vendor::create([
            'user_id' => $otherOwner->id, 'category_id' => $categoryId, 'area_id' => $areaId,
            'business_name' => 'Other Venue', 'slug' => 'other-hardening-venue',
            'status' => 'active', 'published_at' => now(),
        ]);
        $otherPackage = Package::create([
            'vendor_id' => $otherVendor->id, 'name' => 'Other package', 'price' => 90000, 'currency' => 'EGP',
        ]);
        $payload = [
            'vendor_id' => $vendor->id,
            'package_id' => $otherPackage->id,
            'event_type' => 'wedding',
            'event_date' => now()->addMonths(3)->toDateString(),
            'time_slot' => 'evening',
            'guest_count' => 120,
            'contact_phone' => '0100 123 4567',
            'contact_consent' => true,
            'message' => 'Please send the package details.',
        ];

        $this->actingAs($customer)->postJson('/api/v1/inquiries', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('package_id');

        $vendor->update(['published_at' => null]);
        $payload['package_id'] = $package->id;
        $this->actingAs($customer)->postJson('/api/v1/inquiries', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');

        $vendor->update(['published_at' => now()]);
        DB::table('areas')->where('id', $areaId)->update(['is_active' => false]);
        $this->actingAs($customer)->postJson('/api/v1/inquiries', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        DB::table('areas')->where('id', $areaId)->update(['is_active' => true]);

        $headers = ['Idempotency-Key' => 'inquiry-hardening-001', 'X-Client' => 'Android'];
        $first = $this->actingAs($customer)->withHeaders($headers)->postJson('/api/v1/inquiries', $payload)
            ->assertCreated()
            ->assertJsonMissingPath('data.source')
            ->assertJsonMissingPath('data.contact_phone');
        $second = $this->actingAs($customer)->withHeaders($headers)->postJson('/api/v1/inquiries', $payload)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('inquiries', 1);
        $this->assertDatabaseHas('inquiries', [
            'source' => 'mobile',
            'contact_phone' => '+201001234567',
            'contact_consent_version' => 'marketplace-contact-v1',
        ]);
        $this->assertSame(20, strlen($first->json('data.reference')));

        $payload['message'] = 'A different request using the same key.';
        $this->actingAs($customer)->withHeaders($headers)->postJson('/api/v1/inquiries', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
    }

    public function test_quote_expiry_commits_and_acceptance_retry_returns_the_original_booking(): void
    {
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $workflow = app(QuoteWorkflow::class);
        $date = now()->addMonths(3)->toDateString();
        $inquiry = $this->inquiry($customer, $vendor, $package, $date);

        $expiredVersion = $workflow->createVersion($inquiry, $owner, $this->quoteData($package, $date, now()->subMinute()));
        try {
            $workflow->accept($expiredVersion, $customer);
            $this->fail('An expired quote must not be accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('quote', $error->errors());
        }
        $this->assertSame('expired', Quote::where('inquiry_id', $inquiry->id)->firstOrFail()->status);

        $liveVersion = $workflow->createVersion($inquiry->fresh(), $owner, $this->quoteData($package, $date, now()->addDay()));
        $first = $workflow->accept($liveVersion, $customer);
        $replayed = $workflow->accept($liveVersion, $customer);

        $this->assertSame(1, $expiredVersion->version);
        $this->assertSame(2, $liveVersion->version);
        $this->assertSame($first->id, $replayed->id);
        $this->assertSame(1, Booking::where('quote_version_id', $liveVersion->id)->count());
        $this->assertSame(1, $liveVersion->hold()->count());
        $this->assertSame(20, strlen($first->reference));

        $first->availabilityHold->update(['expires_at' => now()->subMinute()]);
        $renewed = $workflow->accept($liveVersion, $customer);

        $this->assertSame($first->id, $renewed->id);
        $this->assertSame('active', $renewed->availabilityHold->status);
        $this->assertTrue($renewed->availabilityHold->expires_at->isFuture());
        $this->assertSame(1, Booking::where('quote_version_id', $liveVersion->id)->count());
        $this->assertSame(1, $liveVersion->hold()->count());
    }

    public function test_suspended_vendor_cannot_quote_accept_or_start_a_payment(): void
    {
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $workflow = app(QuoteWorkflow::class);
        $date = now()->addMonths(3)->toDateString();
        $inquiry = $this->inquiry($customer, $vendor, $package, $date);

        $vendor->update(['status' => 'suspended']);
        try {
            $workflow->createVersion($inquiry, $owner, $this->quoteData($package, $date, now()->addDay()));
            $this->fail('A suspended vendor must not create a quote.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }

        $vendor->update(['status' => 'active']);
        $version = $workflow->createVersion($inquiry->fresh(), $owner, $this->quoteData($package, $date, now()->addDay()));
        $vendor->update(['status' => 'suspended']);
        try {
            $workflow->accept($version, $customer);
            $this->fail('A suspended vendor quote must not create a booking.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }

        $vendor->update(['status' => 'active']);
        $booking = $workflow->accept($version, $customer);
        $vendor->update(['status' => 'suspended']);
        $this->actingAs($customer)->withHeader('Idempotency-Key', 'suspended-payment-001')
            ->postJson('/api/v1/bookings/'.$booking->id.'/pay', ['type' => 'deposit'])
            ->assertConflict();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cancel_releases_inventory_and_completion_is_atomic_and_not_early(): void
    {
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $date = now()->addMonths(2)->toDateString();
        $booking = $this->acceptedBooking($owner, $customer, $vendor, $package, $date);
        $slot = AvailabilitySlot::create([
            'vendor_id' => $vendor->id, 'date' => $date, 'time_slot' => 'evening', 'status' => 'booked',
        ]);

        $this->actingAs($customer)->getJson('/api/v1/bookings/'.$booking->id)
            ->assertOk()
            ->assertJsonPath('data.agreement.snapshot_hash', $booking->snapshot_hash)
            ->assertJsonMissingPath('data.commission_amount')
            ->assertJsonMissingPath('data.vendor_payout_amount');

        $this->actingAs($customer)->patchJson('/api/v1/bookings/'.$booking->id.'/cancel', ['reason' => 'Plans changed.'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('released', $booking->availabilityHold->fresh()->status);
        $this->assertSame('available', $slot->fresh()->status);

        $booking->update([
            'status' => 'confirmed', 'payment_status' => 'paid', 'amount_paid' => $booking->total_amount,
            'protection_status' => 'protected', 'cancelled_at' => null,
        ]);
        $this->actingAs($owner)->patchJson('/api/v1/bookings/'.$booking->id.'/complete')->assertConflict();
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertFalse(ReviewEligibility::where('booking_id', $booking->id)->exists());

        $booking->update(['event_date' => today()->subDay()]);
        $this->actingAs($owner)->patchJson('/api/v1/bookings/'.$booking->id.'/complete')
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertTrue(ReviewEligibility::where('booking_id', $booking->id)->where('reviewer_id', $customer->id)->exists());
    }

    public function test_payment_initiation_reuses_one_attempt_for_the_same_idempotency_key(): void
    {
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $booking = $this->acceptedBooking($owner, $customer, $vendor, $package, now()->addMonths(2)->toDateString());
        $headers = ['Idempotency-Key' => 'payment-hardening-001'];

        $first = $this->actingAs($customer)->withHeaders($headers)
            ->postJson('/api/v1/bookings/'.$booking->id.'/pay', ['type' => 'deposit'])
            ->assertOk()->assertJsonPath('data.mode', 'test');
        $second = $this->actingAs($customer)->withHeaders($headers)
            ->postJson('/api/v1/bookings/'.$booking->id.'/pay', ['type' => 'deposit'])
            ->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.payment_id'), $second->json('data.payment_id'));
        $this->assertSame(1, Payment::where('booking_id', $booking->id)->count());

        $this->actingAs($customer)->withHeaders($headers)
            ->postJson('/api/v1/bookings/'.$booking->id.'/pay', ['type' => 'full'])
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
    }

    public function test_late_payment_is_recorded_and_quarantined_when_another_hold_owns_inventory(): void
    {
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $secondCustomer = User::create([
            'name' => 'Second customer', 'email' => 'second-customer@hardening.test',
            'role' => 'customer', 'status' => 'active', 'phone_verified_at' => now(),
        ]);
        $date = now()->addMonths(3)->toDateString();
        $lateBooking = $this->acceptedBooking($owner, $customer, $vendor, $package, $date);
        $payment = Payment::create([
            'booking_id' => $lateBooking->id, 'user_id' => $customer->id,
            'amount' => $lateBooking->deposit_amount, 'amount_minor' => (int) round((float) $lateBooking->deposit_amount * 100),
            'currency' => 'EGP', 'type' => 'deposit', 'provider' => 'test', 'status' => 'pending',
        ]);
        $lateBooking->availabilityHold->update(['expires_at' => now()->subMinute()]);
        $winningBooking = $this->acceptedBooking($owner, $secondCustomer, $vendor, $package, $date);

        $this->actingAs($customer)->postJson('/api/v1/payments/'.$payment->id.'/test-confirm')
            ->assertOk()->assertJsonPath('data.settlement', 'reconciliation_required');

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('cancelled', $lateBooking->fresh()->status);
        $this->assertSame('disputed', $lateBooking->fresh()->protection_status);
        $this->assertSame('active', $winningBooking->availabilityHold->fresh()->status);
        $this->assertSame(1, FinancialLedgerTransaction::where('payment_id', $payment->id)->where('type', 'payment')->count());
    }

    public function test_pending_refund_blocks_vendor_payout(): void
    {
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $booking = $this->acceptedBooking($owner, $customer, $vendor, $package, now()->addMonths(2)->toDateString());
        $payment = Payment::create([
            'booking_id' => $booking->id, 'user_id' => $customer->id,
            'amount' => $booking->total_amount, 'amount_minor' => (int) round((float) $booking->total_amount * 100),
            'currency' => 'EGP', 'type' => 'full', 'provider' => 'test', 'status' => 'paid', 'paid_at' => now(),
        ]);
        app(MarketplaceBilling::class)->protect($booking);
        $booking->forceFill([
            'status' => 'completed',
            'event_date' => today()->subDays(4),
            'payout_available_at' => now()->subMinute(),
        ])->saveQuietly();
        PaymentRefund::create([
            'payment_id' => $payment->id, 'provider_ref' => 'pending-hardening-refund',
            'request_key' => (string) Str::uuid(), 'amount_minor' => 100,
            'currency' => 'EGP', 'status' => 'pending', 'requested_at' => now(),
        ]);

        try {
            app(MarketplaceBilling::class)->releasePayout($booking->fresh());
            $this->fail('A pending refund must block payout.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }

        $this->assertSame('protected', $booking->fresh()->protection_status);
        $this->assertFalse(FinancialLedgerTransaction::where('booking_id', $booking->id)->where('type', 'payout')->exists());
    }

    public function test_signed_partial_refund_callback_posts_the_refund_exactly_once(): void
    {
        config()->set('services.paymob.hmac', 'hardening-refund-secret');
        [$owner, $customer, $vendor, $package] = $this->marketplaceFixture();
        $booking = $this->acceptedBooking($owner, $customer, $vendor, $package, now()->addMonths(2)->toDateString());
        $payment = Payment::create([
            'booking_id' => $booking->id, 'user_id' => $customer->id,
            'amount' => $booking->total_amount, 'amount_minor' => (int) round((float) $booking->total_amount * 100),
            'currency' => 'EGP', 'type' => 'full', 'provider' => 'paymob',
            'provider_ref' => 'hardening-paymob-order', 'provider_transaction_id' => 'hardening-payment-transaction',
            'status' => 'paid', 'paid_at' => now(),
        ]);
        app(MarketplaceBilling::class)->protect($booking);
        $refund = PaymentRefund::create([
            'payment_id' => $payment->id, 'provider_ref' => 'pending-'.Str::uuid(),
            'request_key' => (string) Str::uuid(), 'amount_minor' => 250000,
            'currency' => 'EGP', 'status' => 'pending', 'requested_at' => now(),
        ]);
        $payload = [
            'amount_cents' => 250000,
            'created_at' => now()->toIso8601String(),
            'currency' => 'EGP',
            'error_occured' => false,
            'has_parent_transaction' => true,
            'id' => 'hardening-refund-event',
            'integration_id' => 12345,
            'is_3d_secure' => false,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => true,
            'is_standalone_payment' => false,
            'is_voided' => false,
            'order' => ['id' => $payment->provider_ref],
            'owner' => 777,
            'pending' => false,
            'source_data' => ['pan' => '1234', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ];
        $hmac = $this->paymobHmac($payload, 'hardening-refund-secret');

        $this->postJson('/api/v1/payments/webhook/paymob?hmac=invalid', ['obj' => $payload])->assertBadRequest();
        $this->postJson('/api/v1/payments/webhook/paymob?hmac='.$hmac, ['obj' => $payload])->assertNoContent();
        $this->postJson('/api/v1/payments/webhook/paymob?hmac='.$hmac, ['obj' => $payload])->assertNoContent();

        $this->assertSame('succeeded', $refund->fresh()->status);
        $this->assertSame('hardening-refund-event', $refund->fresh()->provider_ref);
        $this->assertSame(2500.0, (float) $booking->fresh()->amount_refunded);
        $this->assertSame(1, FinancialLedgerTransaction::where('payment_refund_id', $refund->id)->where('type', 'refund')->count());
    }

    /** @return array{User, User, Vendor, Package, int, int} */
    private function marketplaceFixture(): array
    {
        $owner = User::create([
            'name' => 'Vendor', 'email' => 'vendor@hardening.test', 'role' => 'vendor', 'status' => 'active',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->saveQuietly();
        $customer = User::create([
            'name' => 'Customer', 'email' => 'customer@hardening.test', 'role' => 'customer',
            'status' => 'active', 'phone' => '+201001234567',
        ]);
        $customer->forceFill(['phone_verified_at' => now()])->saveQuietly();
        $governorateId = DB::table('governorates')->insertGetId([
            'name_en' => 'Dakahlia', 'name_ar' => 'Dakahlia', 'slug' => 'hardening-dakahlia',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cityId = DB::table('cities')->insertGetId([
            'governorate_id' => $governorateId, 'name_en' => 'Mansoura', 'name_ar' => 'Mansoura',
            'slug' => config('marketplace.launch_city_slug'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $areaId = DB::table('areas')->insertGetId([
            'city_id' => $cityId, 'name_en' => 'Mansoura', 'name_ar' => 'Mansoura',
            'slug' => 'hardening-area', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $categoryId = DB::table('vendor_categories')->insertGetId([
            'slug' => 'hall', 'name_en' => 'Venues', 'name_ar' => 'Venues',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $vendor = Vendor::create([
            'user_id' => $owner->id, 'category_id' => $categoryId, 'area_id' => $areaId,
            'business_name' => 'Hardening Venue', 'slug' => 'hardening-venue',
            'status' => 'active', 'published_at' => now(),
        ]);
        $package = Package::create([
            'vendor_id' => $vendor->id, 'name' => 'Wedding Package', 'price' => 100000,
            'currency' => 'EGP', 'is_active' => true,
        ]);

        return [$owner, $customer, $vendor, $package, $areaId, $categoryId];
    }

    private function inquiry(User $customer, Vendor $vendor, Package $package, string $date): Inquiry
    {
        return Inquiry::create([
            'reference' => 'INQ-'.strtoupper(Str::random(16)),
            'user_id' => $customer->id, 'vendor_id' => $vendor->id, 'package_id' => $package->id,
            'event_type' => 'wedding', 'event_date' => $date, 'time_slot' => 'evening', 'status' => 'new',
        ]);
    }

    private function acceptedBooking(User $owner, User $customer, Vendor $vendor, Package $package, string $date): Booking
    {
        $workflow = app(QuoteWorkflow::class);
        $version = $workflow->createVersion(
            $this->inquiry($customer, $vendor, $package, $date),
            $owner,
            $this->quoteData($package, $date, now()->addDay()),
        );

        return $workflow->accept($version, $customer);
    }

    private function quoteData(Package $package, string $date, mixed $validUntil): array
    {
        return [
            'package_id' => $package->id, 'event_date' => $date, 'time_slot' => 'evening',
            'guest_count' => 120, 'total_amount' => 100000, 'deposit_amount' => 20000,
            'currency' => 'EGP', 'valid_until' => $validUntil,
        ];
    }

    private function paymobHmac(array $payload, string $secret): string
    {
        $keys = [
            'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
            'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
            'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
            'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
        ];
        $canonical = '';
        foreach ($keys as $key) {
            $value = data_get($payload, $key);
            $canonical .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return hash_hmac('sha512', $canonical, $secret);
    }
}
