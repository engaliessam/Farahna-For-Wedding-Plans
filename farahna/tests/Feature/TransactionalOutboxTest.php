<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ActivityNotifier;
use App\Services\OutboxRelay;
use App\Services\TransactionalOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class TransactionalOutboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('communications.outbox.auto_relay', false);
    }

    public function test_domain_write_and_outbox_event_roll_back_together(): void
    {
        try {
            DB::transaction(function (): void {
                $user = User::create(['name' => 'Rollback', 'email' => 'rollback@outbox.test']);
                app(ActivityNotifier::class)->user($user, 'rollback', 'Rollback', 'Must not survive.');
                throw new RuntimeException('force rollback');
            });
            $this->fail('The transaction should have rolled back.');
        } catch (RuntimeException $exception) {
            $this->assertSame('force rollback', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'rollback@outbox.test']);
        $this->assertDatabaseCount('outbox_messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_relay_delivers_database_notification_once_and_payload_is_encrypted(): void
    {
        $user = User::create(['name' => 'Recipient', 'email' => 'recipient@outbox.test']);
        $outbox = app(TransactionalOutbox::class);
        $event = $outbox->databaseNotification(
            $user,
            ['kind' => 'protected_payment', 'title' => 'Paid', 'body' => 'Secret receipt reference 123.'],
            'payment:123:recipient:'.$user->id,
        );

        $rawPayload = (string) DB::table('outbox_messages')->where('id', $event->id)->value('payload');
        $this->assertStringNotContainsString('Secret receipt reference 123', $rawPayload);
        $this->assertDatabaseMissing('notifications', ['id' => $event->payload['notification_id']]);

        $this->assertSame(1, app(OutboxRelay::class)->relay());
        $this->assertDatabaseHas('outbox_messages', ['id' => $event->id, 'status' => 'processed', 'attempts' => 1]);
        $this->assertDatabaseHas('notifications', ['id' => $event->payload['notification_id'], 'notifiable_id' => $user->id]);
        $this->assertSame(0, app(OutboxRelay::class)->relay());
        $this->assertSame(1, DB::table('notifications')->where('id', $event->payload['notification_id'])->count());
    }

    public function test_optional_channel_preference_skips_delivery_but_transactional_exception_sends(): void
    {
        config()->set('services.whatsapp.token', 'test-token');
        config()->set('services.whatsapp.phone_id', 'test-phone-id');
        config()->set('services.whatsapp.graph_version', 'v20.0');
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'accepted-1']]])]);
        $user = User::create([
            'name' => 'Preference',
            'email' => 'preference@outbox.test',
            'notification_preferences' => ['email' => true, 'whatsapp' => false, 'sms' => false],
        ]);
        $outbox = app(TransactionalOutbox::class);
        $optional = $outbox->whatsapp('+201001234567', 'Optional update', $user->id, 'optional', 'optional-wa');

        app(OutboxRelay::class)->relay();
        $this->assertSame('skipped', $optional->fresh()->status);
        Http::assertNothingSent();

        $required = $outbox->whatsapp('+201001234567', 'Security update', $user->id, 'security', 'security-wa');
        app(OutboxRelay::class)->relay();
        $this->assertSame('processed', $required->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_expired_leases_are_recovered_or_failed_at_the_attempt_limit(): void
    {
        $user = User::create(['name' => 'Lease', 'email' => 'lease@outbox.test']);
        $recoverable = app(TransactionalOutbox::class)->databaseNotification($user, ['kind' => 'lease'], 'lease-recover');
        $recoverable->update([
            'status' => 'processing', 'attempts' => 1, 'lease_token' => fake()->uuid(),
            'leased_until' => now()->subSecond(),
        ]);
        app(OutboxRelay::class)->relay();
        $this->assertDatabaseHas('outbox_messages', ['id' => $recoverable->id, 'status' => 'processed', 'attempts' => 2]);

        $terminal = app(TransactionalOutbox::class)->databaseNotification($user, ['kind' => 'terminal'], 'lease-terminal');
        $terminal->update([
            'status' => 'processing', 'attempts' => $terminal->max_attempts,
            'lease_token' => fake()->uuid(), 'leased_until' => now()->subSecond(),
        ]);
        app(OutboxRelay::class)->relay();
        $this->assertDatabaseHas('outbox_messages', ['id' => $terminal->id, 'status' => 'failed']);
    }

    public function test_notification_defaults_are_persisted_and_profile_updates_each_channel(): void
    {
        $user = User::create(['name' => 'Defaults', 'email' => 'defaults@outbox.test', 'status' => 'active']);
        $this->assertSame(['email' => true, 'whatsapp' => true, 'sms' => false], $user->notification_preferences);

        $this->actingAs($user)->putJson('/api/v1/account/profile', [
            'notification_preferences' => ['email' => false, 'whatsapp' => false, 'sms' => true],
        ])->assertOk()->assertJsonPath('data.notification_preferences.sms', true);

        $this->assertSame(
            ['email' => false, 'whatsapp' => false, 'sms' => true],
            $user->fresh()->notification_preferences,
        );
    }
}
