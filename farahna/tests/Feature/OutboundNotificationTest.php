<?php

namespace Tests\Feature;

use App\Jobs\ProcessOutboxMessage;
use App\Jobs\SendWhatsAppMessage;
use App\Models\OutboxMessage;
use App\Services\Notifier;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OutboundNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_whatsapp_is_recorded_in_an_encrypted_transactional_outbox(): void
    {
        config()->set('communications.outbox.auto_relay', false);

        app(Notifier::class)->whatsapp('+20 100 123 4567', 'Sensitive appeal token: secret-value');

        $message = OutboxMessage::firstOrFail();
        $rawPayload = (string) DB::table('outbox_messages')->value('payload');
        $this->assertSame('provider.whatsapp', $message->type);
        $this->assertSame('201001234567', $message->payload['recipient']);
        $this->assertStringNotContainsString('201001234567', $rawPayload);
        $this->assertStringNotContainsString('secret-value', $rawPayload);
        $this->assertContains(ShouldBeEncrypted::class, class_implements(ProcessOutboxMessage::class));
    }

    public function test_unconfigured_provider_log_does_not_contain_recipient_or_message(): void
    {
        config()->set('services.whatsapp.token', null);
        config()->set('services.whatsapp.phone_id', null);
        Log::shouldReceive('notice')->once()->withArgs(function (string $message, array $context) {
            $serialized = $message.json_encode($context);

            return ! str_contains($serialized, '201001234567')
                && ! str_contains($serialized, 'secret-value');
        });

        (new SendWhatsAppMessage('201001234567', 'Sensitive appeal token: secret-value'))->handle();
    }
}
