<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_ticket_visibility_is_requester_or_support_staff_only(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $outsider = User::create(['name' => 'Other Customer', 'email' => 'other-support@farahna.test', 'role' => 'customer', 'status' => 'active']);
        $outsider->forceFill(['email_verified_at' => now()])->save();
        $ticket = SupportTicket::where('reference', 'SUP-SEED-PAYMENT')->firstOrFail();

        $this->actingAs($couple)->getJson('/api/v1/support/tickets')->assertOk()->assertJsonPath('data.0.reference', 'SUP-SEED-PAYMENT');
        $this->actingAs($outsider)->getJson('/api/v1/support/tickets/'.$ticket->id)->assertNotFound();
    }

    public function test_vendor_can_create_ticket_for_a_booking_they_serve(): void
    {
        $vendor = User::where('email', 'photo@farahna.test')->firstOrFail();
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();

        $this->actingAs($vendor)->postJson('/api/v1/support/tickets', [
            'booking_id' => $booking->id,
            'category' => 'booking',
            'subject' => 'Customer requested a schedule amendment',
            'body' => 'Please confirm whether the protected booking can be amended safely.',
        ])->assertCreated()->assertJsonPath('data.status', 'pending_staff');
    }

    public function test_internal_staff_notes_are_hidden_and_public_reply_updates_status(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $ticket = SupportTicket::where('reference', 'SUP-SEED-PAYMENT')->firstOrFail();

        $this->actingAs($admin)->postJson('/api/v1/support/tickets/'.$ticket->id.'/comments', [
            'body' => 'Internal finance reconciliation note.', 'internal' => true,
        ])->assertCreated();
        $this->actingAs($couple)->getJson('/api/v1/support/tickets')
            ->assertOk()
            ->assertJsonPath('data.0.comments_count', 2)
            ->assertJsonMissing(['body' => 'Internal finance reconciliation note.']);
        $this->actingAs($couple)->getJson('/api/v1/support/tickets/'.$ticket->id)
            ->assertOk()
            ->assertJsonPath('data.comments_count', 2)
            ->assertJsonMissing(['body' => 'Internal finance reconciliation note.']);

        $this->actingAs($couple)->postJson('/api/v1/support/tickets/'.$ticket->id.'/comments', [
            'body' => 'Thank you. Please continue with the provider confirmation.',
        ])->assertCreated();
        $this->assertSame('pending_staff', $ticket->fresh()->status);
    }

    public function test_ticket_cannot_be_assigned_to_user_without_support_permission(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $ticket = SupportTicket::where('reference', 'SUP-SEED-PAYMENT')->firstOrFail();

        $this->actingAs($admin)->patchJson('/api/v1/support/tickets/'.$ticket->id, ['assignee_id' => $couple->id])->assertUnprocessable();
    }
}
