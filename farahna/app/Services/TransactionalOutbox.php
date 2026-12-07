<?php

namespace App\Services;

use App\Jobs\RelayOutboxMessages;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Notifications\MarketplaceActivity;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TransactionalOutbox
{
    public function publish(
        string $type,
        array $payload,
        ?string $dedupeKey = null,
        DateTimeInterface|string|null $availableAt = null,
        ?int $maxAttempts = null,
    ): OutboxMessage {
        $eventId = (string) Str::uuid();
        $dedupe = hash('sha256', $type.'|'.($dedupeKey ?? 'event:'.$eventId));
        $message = OutboxMessage::query()->firstOrCreate(
            ['dedupe_key' => $dedupe],
            [
                'event_id' => $eventId,
                'type' => $type,
                'payload' => $payload,
                'status' => 'pending',
                'attempts' => 0,
                'max_attempts' => max(1, $maxAttempts ?? (int) config('communications.outbox.max_attempts', 8)),
                'available_at' => $availableAt ?? now(),
            ],
        );

        if ($message->wasRecentlyCreated) {
            $this->nudgeRelay();
        }

        return $message;
    }

    public function databaseNotification(
        User $user,
        array $data,
        ?string $dedupeKey = null,
        string $classification = 'transactional',
    ): OutboxMessage {
        return $this->publish('notification.database', [
            'notification_id' => (string) Str::uuid(),
            'notification_type' => MarketplaceActivity::class,
            'recipient_user_id' => $user->getKey(),
            'classification' => $classification,
            'data' => $data,
        ], $dedupeKey);
    }

    public function whatsapp(
        string $recipient,
        string $message,
        ?int $recipientUserId = null,
        string $classification = 'optional',
        ?string $dedupeKey = null,
        ?string $otpCode = null,
    ): OutboxMessage {
        return $this->provider('whatsapp', $recipient, $message, null, $recipientUserId, $classification, $dedupeKey, $otpCode);
    }

    public function sms(
        string $recipient,
        string $message,
        ?int $recipientUserId = null,
        string $classification = 'optional',
        ?string $dedupeKey = null,
    ): OutboxMessage {
        return $this->provider('sms', $recipient, $message, null, $recipientUserId, $classification, $dedupeKey);
    }

    public function email(
        string $recipient,
        string $subject,
        string $message,
        ?int $recipientUserId = null,
        string $classification = 'optional',
        ?string $dedupeKey = null,
    ): OutboxMessage {
        return $this->provider('email', $recipient, $message, $subject, $recipientUserId, $classification, $dedupeKey);
    }

    private function provider(
        string $channel,
        string $recipient,
        string $message,
        ?string $subject,
        ?int $recipientUserId,
        string $classification,
        ?string $dedupeKey,
        ?string $otpCode = null,
    ): OutboxMessage {
        if (! in_array($classification, ['optional', 'transactional', 'security', 'legal'], true)) {
            throw new \InvalidArgumentException('Unsupported outbox message classification.');
        }

        return $this->publish('provider.'.$channel, array_filter([
            'channel' => $channel,
            'recipient' => $recipient,
            'recipient_user_id' => $recipientUserId,
            'subject' => $subject,
            'message' => $message,
            'classification' => $classification,
            'otp_code' => $otpCode,
        ], static fn (mixed $value): bool => $value !== null), $dedupeKey);
    }

    private function nudgeRelay(): void
    {
        if (! config('communications.outbox.auto_relay', true)) {
            return;
        }

        // Test transactions intentionally never commit until teardown. Inline
        // processing keeps existing feature assertions meaningful while rollback
        // still removes the domain row, outbox row, and generated notification.
        if (app()->runningUnitTests() && config('queue.default') === 'sync') {
            app(OutboxRelay::class)->relay();

            return;
        }

        DB::afterCommit(static fn () => RelayOutboxMessages::dispatch());
    }
}
