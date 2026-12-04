<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendWhatsAppMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public int $timeout = 20;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(
        private readonly string $recipient,
        private readonly string $message,
    ) {}

    public function handle(): void
    {
        $token = (string) config('services.whatsapp.token');
        $phoneId = (string) config('services.whatsapp.phone_id');
        $graphVersion = (string) config('services.whatsapp.graph_version');
        if ($token === '' || $phoneId === '' || ! preg_match('/^v\d+\.\d+$/', $graphVersion)) {
            if (app()->environment(['local', 'testing'])) {
                Log::notice('WhatsApp delivery simulated because the provider is not configured.', $this->safeContext());

                return;
            }

            throw new RuntimeException('WhatsApp provider is not configured.');
        }

        $response = $this->request($token)->post(
            'https://graph.facebook.com/'.$graphVersion.'/'.$phoneId.'/messages',
            [
                'messaging_product' => 'whatsapp',
                'to' => $this->recipient,
                'type' => 'text',
                'text' => ['body' => $this->message],
            ],
        );
        if ($response->failed()) {
            throw new RuntimeException('WhatsApp provider rejected an outbound message with HTTP '.$response->status().'.');
        }

        Log::info('WhatsApp message accepted by provider.', $this->safeContext() + [
            'provider_message_id' => data_get($response->json(), 'messages.0.id'),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('WhatsApp delivery failed.', $this->safeContext() + [
            'error_type' => $exception ? $exception::class : null,
        ]);
    }

    private function request(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->retry(2, 250, throw: false);
    }

    /** @return array<string, int|string> */
    private function safeContext(): array
    {
        return [
            'recipient_suffix' => substr($this->recipient, -4),
            'message_sha256' => hash('sha256', $this->message),
            'message_length' => mb_strlen($this->message),
        ];
    }
}
