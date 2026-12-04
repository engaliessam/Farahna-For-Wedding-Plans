<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_guest_cannot_access_authenticated_marketplace_resources(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();

        $this->getJson('/api/v1/bookings/'.$booking->id)->assertUnauthorized();
        $this->getJson('/api/v1/conversations')->assertUnauthorized();
        $this->getJson('/api/v1/support/tickets')->assertUnauthorized();
    }

    public function test_customer_cannot_access_another_customers_objects(): void
    {
        $outsider = User::create([
            'name' => 'Unrelated Customer',
            'email' => 'unrelated-customer@farahna.test',
            'role' => 'customer',
            'status' => 'active',
        ]);
        $outsider->forceFill(['email_verified_at' => now()])->save();
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $conversation = Conversation::where('booking_id', $booking->id)->firstOrFail();
        $ticket = SupportTicket::where('reference', 'SUP-SEED-PAYMENT')->firstOrFail();

        $this->actingAs($outsider)->getJson('/api/v1/bookings/'.$booking->id)->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/v1/conversations/'.$conversation->id.'/messages')->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/v1/support/tickets/'.$ticket->id)->assertNotFound();
        $this->actingAs($outsider)->postJson('/api/v1/support/tickets/'.$ticket->id.'/comments', [
            'body' => 'I must not be able to add a reply to this ticket.',
        ])->assertNotFound();
    }

    public function test_customer_cannot_pay_for_or_confirm_another_customers_booking(): void
    {
        $outsider = User::create([
            'name' => 'Payment Outsider',
            'email' => 'payment-outsider@farahna.test',
            'role' => 'customer',
            'status' => 'active',
        ]);
        $outsider->forceFill(['email_verified_at' => now()])->save();
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $payment = Payment::where('booking_id', $booking->id)->firstOrFail();

        $this->actingAs($outsider)->postJson('/api/v1/bookings/'.$booking->id.'/pay')->assertNotFound();
        $this->actingAs($outsider)->postJson('/api/v1/payments/'.$payment->id.'/test-confirm')->assertForbidden();
    }

    public function test_vendor_cannot_mutate_another_vendors_inquiry_or_review(): void
    {
        $unrelatedVendor = User::where('email', 'venue@farahna.test')->firstOrFail();
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $inquiry = Inquiry::create([
            'reference' => 'INQ-IDOR-MATRIX',
            'user_id' => $customer->id,
            'vendor_id' => $booking->vendor_id,
            'event_type' => 'wedding',
            'event_date' => now()->addMonths(5)->toDateString(),
            'time_slot' => 'evening',
            'status' => 'new',
        ]);
        $review = Review::whereHas('vendor', fn ($query) => $query->where('user_id', '!=', $unrelatedVendor->id))->firstOrFail();

        $this->actingAs($unrelatedVendor)->patchJson('/api/v1/vendor/inquiries/'.$inquiry->id, [
            'status' => 'contacted',
        ])->assertNotFound();
        $this->actingAs($unrelatedVendor)->patchJson('/api/v1/vendor/reviews/'.$review->id.'/respond', [
            'response' => 'This response must not be accepted.',
        ])->assertNotFound();
    }

    public function test_non_admin_cannot_use_admin_dispute_actions(): void
    {
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $dispute = BookingDispute::where('reference', 'DSP-SEED-OPEN')->firstOrFail();

        $this->actingAs($customer)->patchJson('/api/v1/admin/disputes/'.$dispute->id.'/resolve', [
            'resolution' => 'no_action',
            'notes' => 'This customer must not be able to resolve a dispute.',
        ])->assertForbidden();
    }
}
