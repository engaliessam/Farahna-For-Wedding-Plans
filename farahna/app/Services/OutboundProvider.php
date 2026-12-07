<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class OutboundProvider
{
    public function whatsapp(string $recipient, string $message, ?string $otpCode = null): void
    {
        $digits = preg_replace('/\D/', '', $recipient) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            throw new RuntimeException('The WhatsApp recipient is invalid.');
        }

        $token = (string) config('services.whatsapp.token');
        $phoneId = (string) config('services.whatsapp.phone_id');
        $graphVersion = (string) config('services.whatsapp.graph_version', 'v20.0');
        if ($token === '' || $phoneId === '' || ! preg_match('/^v\d+\.\d+$/', $graphVersion)) {
            if (app()->environment(['local', 'testing'])) {
                Log::notice('WhatsApp outbox delivery simulated because the provider is not configured.', $this->safeContext($digits, $message));

                return;
            }

            throw new RuntimeException('WhatsApp provider is not configured.');
        }

        $response = $this->http($token)->post(
            'https://graph.facebook.com/'.$graphVersion.'/'.$phoneId.'/messages',
            $this->whatsappBody($digits, $message, $otpCode),
        );
        if ($response->failed()) {
            throw new RuntimeException('WhatsApp provider rejected the outbound message with HTTP '.$response->status().'.');
        }

        Log::info('WhatsApp outbox message accepted.', $this->safeContext($digits, $message) + [
            'provider_message_id' => data_get($response->json(), 'messages.0.id'),
        ]);
    }

    public function sms(string $recipient, string $message): void
    {
        $key = (string) config('services.sms.key');
        $url = (string) config('services.sms.url');
        if ($key === '' || $url === '') {
            if (app()->environment(['local', 'testing'])) {
                Log::notice('SMS outbox delivery simulated because the provider is not configured.', $this->safeContext($recipient, $message));

                return;
            }

            throw new RuntimeException('SMS provider is not configured.');
        }

        $response = $this->http($key)->post($url, ['to' => $recipient, 'message' => $message]);
        if ($response->failed()) {
            throw new RuntimeException('SMS provider rejected the outbound message with HTTP '.$response->status().'.');
        }
    }

    public function email(string $recipient, string $subject, string $message): void
    {
        $mailer = (string) config('mail.default');
        $transport = (string) config("mail.mailers.{$mailer}.transport", $mailer);
        if (! app()->environment(['local', 'testing']) && in_array($transport, ['array', 'log'], true)) {
            throw new RuntimeException('A deliverable private mail transport is not configured.');
        }

        Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject($subject));
    }

    /** @return array<string, mixed> */
    private function whatsappBody(string $digits, string $message, ?string $otpCode): array
    {
        $template = (string) config('services.whatsapp.otp_template');
        if ($otpCode === null || $template === '') {
            return [
                'messaging_product' => 'whatsapp',
                'to' => $digits,
                'type' => 'text',
                'text' => ['body' => $message],
            ];
        }

        // Meta authentication templates take the code as the body parameter and
        // again for the copy-code button.
        return [
            'messaging_product' => 'whatsapp',
            'to' => $digits,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => (string) config('services.whatsapp.otp_template_language', 'en')],
                'components' => [
                    ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $otpCode]]],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $otpCode]]],
                ],
            ],
        ];
    }

    private function http(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->retry(2, 250, throw: false);
    }

    /** @return array<string, int|string> */
    private function safeContext(string $recipient, string $message): array
    {
        return [
            'recipient_hash' => hash('sha256', mb_strtolower($recipient)),
            'message_sha256' => hash('sha256', $message),
            'message_length' => mb_strlen($message),
        ];
    }
}
