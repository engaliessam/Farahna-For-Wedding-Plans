<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\FinancialLedgerEntry;
use App\Models\FinancialLedgerTransaction;
use App\Models\PromotedListing;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Vendor;
use App\Services\MarketplaceBilling;
use App\Services\PaymentService;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_public_marketplace_is_mansoura_only_and_labels_live_sponsors(): void
    {
        $response = $this->getJson('/api/v1/vendors')->assertOk();
        $slugs = collect($response->json('data'))->pluck('slug');

        $this->assertFalse($slugs->contains('outside-market-hall'));
        $this->assertSame('delta-lens-mansoura', $response->json('data.0.slug'));
        $this->assertTrue($response->json('data.0.is_sponsored'));
        $this->assertSame('Sponsored', $response->json('data.0.sponsorship_label'));
    }

    public function test_plans_expose_the_three_commission_tiers(): void
    {
        $this->getJson('/api/v1/marketplace/plans')->assertOk()
            ->assertJsonPath('data.0.code', 'starter')
            ->assertJsonPath('data.0.commission_rate', '10.00')
            ->assertJsonPath('data.1.commission_rate', '7.00')
            ->assertJsonPath('data.2.commission_rate', '5.00');
    }

    public function test_business_model_seeder_is_safe_to_run_repeatedly(): void
    {
        $this->seed(BusinessModelSeeder::class);

        $this->assertSame(1, User::where('email', 'admin@farahna.test')->count());
        $this->assertSame(1, User::where('email', 'couple@farahna.test')->count());
        $this->assertSame(1, Vendor::where('slug', 'nile-garden-mansoura')->count());
        $this->assertNotNull(User::where('email', 'couple@farahna.test')->firstOrFail()->phone_verified_at);
    }

    public function test_paid_plan_starts_as_a_bounded_trial_and_updates_commission(): void
    {
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $this->actingAs($owner)->postJson('/api/v1/vendor/billing/subscription', ['plan_code' => 'growth'])
            ->assertCreated()->assertJsonPath('data.status', 'trialing')->assertJsonPath('data.plan.code', 'growth');

        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();
        $this->assertSame(7.0, (float) $vendor->fresh()->commissionAgreement->commission_rate);
    }

    public function test_protected_booking_uses_active_plan_rate_idempotently(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        app(MarketplaceBilling::class)->protect($booking);
        app(MarketplaceBilling::class)->protect($booking->fresh());

        $booking->refresh();
        $this->assertSame(7.0, (float) $booking->commission_rate);
        $this->assertSame(2800.0, (float) $booking->platform_fee_amount);
        $this->assertSame(5200.0, (float) $booking->vendor_payout_amount);
        $this->assertSame(8000.0, (float) $booking->amount_paid);
        $this->assertSame('protected', $booking->protection_status);
        $this->assertSame(1, $booking->commissionRecord()->count());
        $this->assertSame(1, FinancialLedgerTransaction::where('idempotency_key', 'payment:'.$booking->payments()->first()->id)->count());

        $transaction = FinancialLedgerTransaction::where('booking_id', $booking->id)->where('type', 'payment')->firstOrFail();
        $this->assertSame(
            (float) FinancialLedgerEntry::where('financial_ledger_transaction_id', $transaction->id)->sum('debit'),
            (float) FinancialLedgerEntry::where('financial_ledger_transaction_id', $transaction->id)->sum('credit'),
        );
    }

    public function test_expired_promotion_is_not_live(): void
    {
        $this->assertSame(1, PromotedListing::live()->count());
        $this->assertSame(3, SubscriptionPlan::where('is_active', true)->count());
    }

    public function test_public_profile_hides_contact_and_only_engaged_customer_can_reveal_it(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $this->getJson('/api/v1/vendors/'.$vendor->slug)->assertOk()
            ->assertJsonMissingPath('data.phone')->assertJsonMissingPath('data.whatsapp');

        $unengaged = User::create([
            'name' => 'No Quote', 'email' => 'noquote@farahna.test', 'role' => 'customer', 'status' => 'active',
        ]);
        $unengaged->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($unengaged)->getJson("/api/v1/vendors/{$vendor->id}/contact")->assertUnprocessable();

        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $this->actingAs($couple)->getJson("/api/v1/vendors/{$vendor->id}/contact")
            ->assertOk()
            ->assertJsonPath('data.channel', 'phone')
            ->assertJsonPath('data.phone', '+201099990004')
            ->assertJsonMissingPath('data.whatsapp')
            ->assertJsonMissingPath('data.email');
        $this->assertDatabaseCount('contact_reveals', 1);
        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $couple->id,
            'action' => 'vendor.contact_revealed',
            'subject_id' => $vendor->id,
        ]);
    }

    public function test_protected_contact_reveals_only_the_requested_channel(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $vendor->update(['email' => 'bookings@delta-lens.test']);
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();

        $this->actingAs($couple)->getJson("/api/v1/vendors/{$vendor->id}/contact?channel=email")
            ->assertOk()
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.email', 'bookings@delta-lens.test')
            ->assertJsonMissingPath('data.phone')
            ->assertJsonMissingPath('data.whatsapp');
        $this->assertDatabaseHas('contact_reveals', [
            'vendor_id' => $vendor->id,
            'customer_id' => $couple->id,
            'channel' => 'email',
        ]);
        $metadata = json_decode((string) DB::table('audit_events')->where('action', 'vendor.contact_revealed')->value('metadata'), true);
        $this->assertSame('email', $metadata['channel']);
    }

    public function test_dispute_is_party_scoped_and_duplicate_open_disputes_are_rejected(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $outsider = User::create([
            'name' => 'Outsider', 'email' => 'outsider@farahna.test', 'role' => 'customer', 'status' => 'active',
        ]);
        $outsider->forceFill(['email_verified_at' => now()])->save();
        $payload = ['reason' => 'service_scope', 'description' => 'The written package scope does not match the confirmed agreement.'];

        $this->actingAs($outsider)->postJson("/api/v1/bookings/{$booking->id}/disputes", $payload)->assertNotFound();
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $this->actingAs($couple)->postJson("/api/v1/bookings/{$booking->id}/disputes", $payload)->assertCreated();
        $this->actingAs($couple)->postJson("/api/v1/bookings/{$booking->id}/disputes", $payload)->assertConflict();
        $this->assertSame('disputed', $booking->fresh()->protection_status);
    }

    public function test_only_admin_can_release_an_undisputed_completed_payout(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-STARTER')->firstOrFail();
        $booking->update(['status' => 'completed']);
        $vendorOwner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $this->actingAs($vendorOwner)->postJson("/api/v1/admin/bookings/{$booking->id}/release-payout")->assertForbidden();

        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $this->actingAs($admin)->postJson("/api/v1/admin/bookings/{$booking->id}/release-payout")
            ->assertConflict();
        $booking->forceFill([
            'event_date' => today()->subDays(4),
            'payout_available_at' => now()->subMinute(),
        ])->saveQuietly();
        $this->actingAs($admin)->postJson("/api/v1/admin/bookings/{$booking->id}/release-payout")
            ->assertOk()->assertJsonPath('data.protection_status', 'released');
        $this->assertSame(0.0, (float) $booking->fresh()->vendor_payout_amount);
        $this->assertDatabaseHas('financial_ledger_transactions', ['booking_id' => $booking->id, 'type' => 'payout']);
    }

    public function test_admin_can_issue_policy_limited_test_refund_with_balanced_ledger(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();

        $this->actingAs($admin)->postJson("/api/v1/admin/bookings/{$booking->id}/refund", [
            'reason' => 'Approved cancellation under the snapshotted policy.',
        ])->assertCreated()->assertJsonPath('data.0.status', 'succeeded');

        $booking->refresh();
        $this->assertSame(6000.0, (float) $booking->amount_refunded);
        $this->assertSame(1300.0, (float) $booking->vendor_payout_amount);
        $this->assertSame(700.0, (float) $booking->platform_fee_amount);
        $refundTransaction = FinancialLedgerTransaction::where('booking_id', $booking->id)->where('type', 'refund')->firstOrFail();
        $this->assertSame(
            (float) FinancialLedgerEntry::where('financial_ledger_transaction_id', $refundTransaction->id)->sum('debit'),
            (float) FinancialLedgerEntry::where('financial_ledger_transaction_id', $refundTransaction->id)->sum('credit'),
        );

        $this->actingAs($admin)->postJson("/api/v1/admin/bookings/{$booking->id}/refund", [
            'amount' => 1, 'reason' => 'Duplicate refund must not exceed policy allowance.',
        ])->assertUnprocessable();
    }

    public function test_paymob_refund_sends_original_transaction_and_waits_for_callback(): void
    {
        config()->set('services.paymob.api_key', 'test-api-key');
        config()->set('services.paymob.base_url', 'https://accept.paymob.com');
        Http::fake([
            'https://accept.paymob.com/api/auth/tokens' => Http::response(['token' => 'auth-token']),
            'https://accept.paymob.com/api/acceptance/void_refund/refund' => Http::response(['success' => true, 'id' => 98765]),
        ]);
        $payment = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail()->payments()->firstOrFail();
        $payment->update(['provider' => 'paymob', 'provider_transaction_id' => '7654321']);

        $result = app(PaymentService::class)->refund($payment, 250000);

        $this->assertSame('paymob', $result['mode']);
        $this->assertSame('98765', $result['provider_ref']);
        Http::assertSent(fn ($request) => $request->url() === 'https://accept.paymob.com/api/acceptance/void_refund/refund'
            && $request['transaction_id'] === 7654321 && $request['amount_cents'] === 250000);
    }

    public function test_real_paymob_refund_fails_closed_without_credentials(): void
    {
        config()->set('services.paymob.api_key', null);
        $payment = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail()->payments()->firstOrFail();
        $payment->update(['provider' => 'paymob', 'provider_transaction_id' => '7654321']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Paymob refund credentials are not configured.');
        app(PaymentService::class)->refund($payment, 10000);
    }

    public function test_released_payout_cannot_be_automatically_refunded(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-COMPLETE')->firstOrFail();
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $this->actingAs($admin)->postJson("/api/v1/admin/bookings/{$booking->id}/refund", [
            'reason' => 'A released payout requires the manual clawback process.',
        ])->assertUnprocessable();
    }

    public function test_admin_refund_resolution_settles_test_dispute_immediately(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $dispute = $this->actingAs($couple)->postJson("/api/v1/bookings/{$booking->id}/disputes", [
            'reason' => 'vendor_no_show',
            'description' => 'The vendor confirmed they would not attend or provide the agreed service.',
        ])->assertCreated()->json('data');
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();

        $this->actingAs($admin)->patchJson('/api/v1/admin/disputes/'.$dispute['id'].'/resolve', [
            'resolution' => 'refund_approved', 'notes' => 'Full refund approved because the vendor cannot provide the service.',
        ])->assertOk()->assertJsonPath('data.status', 'resolved')->assertJsonPath('refunds.0.status', 'succeeded');

        $booking->refresh();
        $this->assertSame(8000.0, (float) $booking->amount_refunded);
        $this->assertSame('refunded', $booking->protection_status);
    }
}
