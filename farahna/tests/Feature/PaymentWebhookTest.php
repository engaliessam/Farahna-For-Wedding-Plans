<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\FinancialLedgerTransaction;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Models\Vendor;
use App\Services\QuoteWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const HMAC_SECRET = 'paymob-test-hmac-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.paymob.hmac', self::HMAC_SECRET);
    }

    public function test_valid_callback_settles_once_and_replay_is_idempotent(): void
    {
        [$booking, $payment] = $this->pendingPayment('paymob-order-success');
        $this->assertSame(0, Conversation::where('booking_id', $booking->id)->count());
        $payload = $this->callbackPayload($payment, 'paymob-event-success');
        $hmac = $this->hmac($payload);

        $this->postJson('/api/v1/payments/webhook/paymob?hmac='.$hmac, ['obj' => $payload])->assertNoContent();
        $this->postJson('/api/v1/payments/webhook/paymob?hmac='.$hmac, ['obj' => $payload])->assertNoContent();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertSame('deposit_paid', $booking->fresh()->status);
        $this->assertSame('partial', $booking->fresh()->payment_status);
        $this->assertSame('protected', $booking->fresh()->protection_status);
        $this->assertGreaterThan(0, (float) $booking->fresh()->amount_paid);
        $this->assertSame('converted', $booking->availabilityHold->fresh()->status);
        $conversation = Conversation::where('booking_id', $booking->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$booking->user_id, $booking->vendor->user_id],
            $conversation->activeParticipants()->pluck('users.id')->all(),
        );
        $this->assertSame(1, PaymentWebhookEvent::where('provider_event_id', 'paymob-event-success')->count());
        $this->assertSame(1, FinancialLedgerTransaction::where('payment_id', $payment->id)->where('type', 'payment')->count());
    }

    public function test_invalid_signature_fails_closed(): void
    {
        [, $payment] = $this->pendingPayment('paymob-order-invalid-signature');
        $payload = $this->callbackPayload($payment, 'paymob-event-invalid-signature');

        $this->postJson('/api/v1/payments/webhook/paymob?hmac=invalid', ['obj' => $payload])
            ->assertBadRequest();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseMissing('payment_webhook_events', [
            'provider_event_id' => 'paymob-event-invalid-signature',
        ]);
    }

    public function test_amount_or_currency_mismatch_cannot_settle_payment(): void
    {
        [, $payment] = $this->pendingPayment('paymob-order-mismatch');
        $payload = $this->callbackPayload($payment, 'paymob-event-mismatch');
        $payload['amount_cents']++;

        $this->postJson('/api/v1/payments/webhook/paymob?hmac='.$this->hmac($payload), ['obj' => $payload])
            ->assertConflict();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseHas('payment_webhook_events', [
            'provider_event_id' => 'paymob-event-mismatch',
            'signature_valid' => true,
            'status' => 'failed',
            'failure_reason' => 'Amount or currency mismatch',
        ]);
    }

    /** @return array{Booking, Payment} */
    private function pendingPayment(string $providerReference): array
    {
        $vendorOwner = User::create(['name' => 'Vendor', 'email' => $providerReference.'-vendor@example.com', 'role' => 'vendor']);
        $customer = User::create(['name' => 'Customer', 'email' => $providerReference.'-customer@example.com']);
        $governorate = DB::table('governorates')->insertGetId([
            'name_en' => 'Dakahlia', 'name_ar' => 'Dakahlia', 'slug' => $providerReference.'-governorate',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $city = DB::table('cities')->insertGetId([
            'governorate_id' => $governorate, 'name_en' => 'Mansoura', 'name_ar' => 'Mansoura',
            'slug' => $providerReference.'-city', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $area = DB::table('areas')->insertGetId([
            'city_id' => $city, 'name_en' => 'Mansoura', 'name_ar' => 'Mansoura',
            'slug' => $providerReference.'-area', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $category = DB::table('vendor_categories')->insertGetId([
            'slug' => 'hall', 'name_en' => 'Venues', 'name_ar' => 'Venues',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $vendor = Vendor::create([
            'user_id' => $vendorOwner->id, 'category_id' => $category, 'area_id' => $area,
            'business_name' => 'Webhook Test Venue', 'slug' => $providerReference.'-venue', 'status' => 'active',
        ]);
        $package = Package::create(['vendor_id' => $vendor->id, 'name' => 'Wedding Package', 'price' => 100000, 'currency' => 'EGP']);
        $eventDate = now()->addMonths(3)->toDateString();
        $inquiry = Inquiry::create([
            'reference' => 'INQ-'.strtoupper(substr(hash('sha256', $providerReference), 0, 12)),
            'user_id' => $customer->id, 'vendor_id' => $vendor->id, 'package_id' => $package->id,
            'event_type' => 'wedding', 'event_date' => $eventDate, 'time_slot' => 'evening', 'status' => 'new',
        ]);
        $workflow = app(QuoteWorkflow::class);
        $version = $workflow->createVersion($inquiry, $vendorOwner, [
            'package_id' => $package->id, 'event_date' => $eventDate, 'time_slot' => 'evening',
            'starts_at' => '18:00', 'ends_at' => '20:00',
            'guest_count' => 120, 'total_amount' => 100000, 'deposit_amount' => 20000,
            'currency' => 'EGP', 'valid_until' => now()->addDays(2),
        ]);
        $booking = $workflow->accept($version, $customer);
        $this->assertSame('18:00:00', $version->starts_at);
        $this->assertSame('20:00:00', $booking->ends_at);
        $this->assertSame('18:00:00', $booking->availabilityHold->starts_at);
        $payment = Payment::create([
            'booking_id' => $booking->id, 'user_id' => $customer->id, 'amount' => 20000,
            'amount_minor' => 2000000, 'currency' => 'EGP', 'type' => 'deposit',
            'provider' => 'paymob', 'provider_ref' => $providerReference, 'status' => 'pending',
        ]);

        return [$booking, $payment];
    }

    private function callbackPayload(Payment $payment, string $eventId): array
    {
        return [
            'amount_cents' => $payment->amount_minor,
            'created_at' => now()->toIso8601String(),
            'currency' => $payment->currency,
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => $eventId,
            'integration_id' => 12345,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => $payment->provider_ref],
            'owner' => 777,
            'pending' => false,
            'source_data' => ['pan' => '1234', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ];
    }

    private function hmac(array $payload): string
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

        return hash_hmac('sha512', $canonical, self::HMAC_SECRET);
    }
}
