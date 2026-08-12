<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Outbound notifications. WhatsApp-first to match how Egyptian vendors and
 * couples actually communicate. Sends via the WhatsApp Cloud API when
 * configured; otherwise logs (dev) so the flow is testable without a provider.
 */
class Notifier
{
    public function whatsapp(?string $phone, string $text): void
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') {
            return;
        }

        if (config('services.whatsapp.token') && config('services.whatsapp.phone_id')) {
            Http::withToken(config('services.whatsapp.token'))->post(
                'https://graph.facebook.com/v20.0/'.config('services.whatsapp.phone_id').'/messages',
                ['messaging_product' => 'whatsapp', 'to' => $digits, 'type' => 'text', 'text' => ['body' => $text]]
            );

            return;
        }

        Log::info("[WhatsApp→{$digits}] {$text}");
    }
}
