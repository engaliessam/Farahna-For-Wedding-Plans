<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MarketplaceActivity;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_user_can_list_filter_and_mark_only_their_notifications_as_read(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = User::where('email', 'photo@farahna.test')->firstOrFail();
        $response = $this->actingAs($couple)->getJson('/api/v1/notifications?unread=1&kind=seed_welcome')
            ->assertOk()->assertJsonPath('data.data.0.data.kind', 'seed_welcome');
        $notificationId = $response->json('data.data.0.id');

        $this->actingAs($vendor)->patchJson("/api/v1/notifications/{$notificationId}/read")->assertNotFound();
        $this->actingAs($couple)->patchJson("/api/v1/notifications/{$notificationId}/read")->assertOk()->assertJsonPath('data.id', $notificationId);
        $this->assertNotNull($couple->notifications()->findOrFail($notificationId)->read_at);
    }

    public function test_unread_count_and_read_all_are_scoped_to_current_user(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = User::where('email', 'photo@farahna.test')->firstOrFail();
        $vendorUnread = $vendor->unreadNotifications()->count();

        $this->actingAs($couple)->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.count', $couple->unreadNotifications()->count());
        $this->actingAs($couple)->patchJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->assertSame(0, $couple->fresh()->unreadNotifications()->count());
        $this->assertSame($vendorUnread, $vendor->fresh()->unreadNotifications()->count());
    }

    public function test_unread_query_boolean_filters_both_states(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $read = $couple->notifications()->where('data->kind', 'seed_welcome')->firstOrFail();
        $read->markAsRead();
        $couple->notify(new MarketplaceActivity('still_unread', 'Unread', 'This notification is unread.'));

        $this->actingAs($couple)->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.data.kind', 'still_unread')
            ->assertJsonMissing(['id' => $read->id]);
        $this->actingAs($couple)->getJson('/api/v1/notifications?unread=0')
            ->assertOk()
            ->assertJsonFragment(['id' => $read->id])
            ->assertJsonMissing(['kind' => 'still_unread']);
    }

    public function test_retrying_same_message_does_not_duplicate_recipient_notification(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = User::where('email', 'photo@farahna.test')->firstOrFail();
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $conversationId = $this->actingAs($couple)->postJson("/api/v1/bookings/{$booking->id}/conversation")->assertCreated()->json('data.id');
        $payload = ['client_id' => (string) Str::uuid(), 'body' => 'Can we confirm the final timeline?'];

        $this->actingAs($couple)->postJson("/api/v1/conversations/{$conversationId}/messages", $payload)->assertCreated();
        $this->actingAs($couple)->postJson("/api/v1/conversations/{$conversationId}/messages", $payload)->assertCreated();
        $this->assertSame(1, $vendor->notifications()->where('data->kind', 'message_received')->count());
    }

    public function test_manual_conversation_open_cannot_bypass_protected_settlement_policy(): void
    {
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = User::where('email', 'photo@farahna.test')->firstOrFail()->vendors()->firstOrFail();
        $booking = Booking::create([
            'reference' => 'BKG-FORGED-CHAT-GATE',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'event_type' => 'wedding',
            'event_date' => now()->addMonths(8),
            'time_slot' => 'daytime',
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'total_amount' => 10000,
            'deposit_amount' => 2000,
            'amount_paid' => 2000,
            'currency' => 'EGP',
            'status' => 'deposit_paid',
            'payment_status' => 'partial',
            'protection_status' => 'protected',
        ]);

        $this->assertDatabaseMissing('conversations', ['booking_id' => $booking->id]);
        $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$booking->id}/conversation")
            ->assertConflict();
        $this->assertDatabaseMissing('conversations', ['booking_id' => $booking->id]);
    }

    public function test_conversation_inbox_exposes_latest_message_and_server_side_unread_count(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $conversation = $this->actingAs($couple)->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1)
            ->assertJsonPath('data.0.latest_message.sequence', 2)
            ->json('data.0');

        $this->actingAs($couple)->patchJson('/api/v1/conversations/'.$conversation['id'].'/read', ['sequence' => 2])->assertNoContent();
        $this->actingAs($couple)->patchJson('/api/v1/conversations/'.$conversation['id'].'/read', ['sequence' => 1])->assertNoContent();
        $this->assertDatabaseHas('conversation_participants', [
            'conversation_id' => $conversation['id'],
            'user_id' => $couple->id,
            'last_read_sequence' => 2,
        ]);
        $this->actingAs($couple)->getJson('/api/v1/conversations')->assertOk()->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_senders_do_not_count_their_own_messages_as_unread(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $conversation = Conversation::whereHas('booking', fn ($query) => $query->where('reference', 'BKG-SEED-GROWTH'))->firstOrFail();

        $this->actingAs($couple)->postJson('/api/v1/conversations/'.$conversation->id.'/messages', [
            'client_id' => (string) Str::uuid(),
            'body' => 'My outgoing message must not increase my unread badge.',
        ])->assertCreated();

        $this->actingAs($couple)->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1);
    }

    public function test_client_id_is_namespaced_by_sender_and_departed_users_are_not_notified_or_exposed(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = User::where('email', 'photo@farahna.test')->firstOrFail();
        $departed = User::create([
            'name' => 'Former participant',
            'email' => 'departed-chat@farahna.test',
            'role' => 'vendor',
            'status' => 'active',
        ]);
        $conversation = Conversation::whereHas('booking', fn ($query) => $query->where('reference', 'BKG-SEED-GROWTH'))->firstOrFail();
        $conversation->participants()->attach($departed->id, ['left_at' => now()]);
        $clientId = (string) Str::uuid();

        $this->actingAs($couple)->postJson('/api/v1/conversations/'.$conversation->id.'/messages', [
            'client_id' => $clientId,
            'body' => 'Customer namespace.',
        ])->assertCreated();
        $this->actingAs($vendor)->postJson('/api/v1/conversations/'.$conversation->id.'/messages', [
            'client_id' => $clientId,
            'body' => 'Vendor namespace.',
        ])->assertCreated();

        $this->assertSame(2, Message::where('conversation_id', $conversation->id)->where('client_id', $clientId)->count());
        $this->assertSame(0, $departed->notifications()->where('data->kind', 'message_received')->count());
        $this->actingAs($couple)->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonMissing(['id' => $departed->id, 'name' => 'Former participant']);
    }
}
