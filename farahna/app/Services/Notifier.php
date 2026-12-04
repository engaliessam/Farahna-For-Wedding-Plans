<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Outbound notifications. WhatsApp-first to match how Egyptian vendors and
 * couples actually communicate. Sends via the WhatsApp Cloud API when
 * configured. Provider payloads are encrypted in the transactional outbox;
 * the relay handles delivery only after the domain transaction commits.
 */
class Notifier
{
    public function __construct(private readonly TransactionalOutbox $outbox) {}

    public function whatsapp(?string $phone, string $text, ?User $recipient = null, string $classification = 'optional', ?string $dedupeKey = null): void
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') {
            return;
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            Log::warning('WhatsApp message was not queued because the recipient is invalid.', [
                'recipient_suffix' => substr($digits, -4),
                'message_sha256' => hash('sha256', $text),
            ]);

            return;
        }

        $this->outbox->whatsapp($digits, $text, $recipient?->id, $classification, $dedupeKey);
    }

    public function email(?string $email, string $subject, string $text, ?User $recipient = null, string $classification = 'optional', ?string $dedupeKey = null): void
    {
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->outbox->email($email, $subject, $text, $recipient?->id, $classification, $dedupeKey);
    }

    public function sms(?string $phone, string $text, ?User $recipient = null, string $classification = 'optional', ?string $dedupeKey = null): void
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return;
        }

        $this->outbox->sms($digits, $text, $recipient?->id, $classification, $dedupeKey);
    }
}
