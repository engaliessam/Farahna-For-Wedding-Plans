<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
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

    public function test_conversation_inbox_exposes_latest_message_and_server_side_unread_count(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $conversation = $this->actingAs($couple)->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1)
            ->assertJsonPath('data.0.latest_message.sequence', 2)
            ->json('data.0');

        $this->actingAs($couple)->patchJson('/api/v1/conversations/'.$conversation['id'].'/read', ['sequence' => 2])->assertNoContent();
        $this->actingAs($couple)->getJson('/api/v1/conversations')->assertOk()->assertJsonPath('data.0.unread_count', 0);
    }
}
