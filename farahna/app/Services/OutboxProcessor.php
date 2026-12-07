<?php

namespace App\Services;

use App\Models\OutboxMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class OutboxProcessor
{
    public function __construct(
        private readonly NotificationPreferences $preferences,
        private readonly OutboundProvider $providers,
    ) {}

    /** @return 'processed'|'skipped' */
    public function process(OutboxMessage $message): string
    {
        $payload = $message->payload;
        if (! is_array($payload)) {
            throw new RuntimeException('The outbox payload could not be decrypted.');
        }

        return match ($message->type) {
            'notification.database' => $this->databaseNotification($payload),
            'provider.whatsapp', 'provider.sms', 'provider.email' => $this->provider($payload),
            default => throw new RuntimeException('Unsupported outbox event type: '.$message->type),
        };
    }

    /** @return 'processed'|'skipped' */
    private function databaseNotification(array $payload): string
    {
        $user = User::withTrashed()->find($payload['recipient_user_id'] ?? null);
        if (! $user) {
            return 'skipped';
        }

        DB::table('notifications')->insertOrIgnore([
            'id' => $payload['notification_id'],
            'type' => $payload['notification_type'],
            'notifiable_type' => User::class,
            'notifiable_id' => $user->getKey(),
            'data' => json_encode($payload['data'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return 'processed';
    }

    /** @return 'processed'|'skipped' */
    private function provider(array $payload): string
    {
        $channel = (string) ($payload['channel'] ?? '');
        $classification = (string) ($payload['classification'] ?? 'optional');
        $user = isset($payload['recipient_user_id'])
            ? User::withTrashed()->find($payload['recipient_user_id'])
            : null;

        if (isset($payload['recipient_user_id']) && ! $user) {
            return 'skipped';
        }
        if (! $this->preferences->allows($user, $channel, $classification)) {
            return 'skipped';
        }

        match ($channel) {
            'whatsapp' => $this->providers->whatsapp((string) $payload['recipient'], (string) $payload['message'], isset($payload['otp_code']) ? (string) $payload['otp_code'] : null),
            'sms' => $this->providers->sms((string) $payload['recipient'], (string) $payload['message']),
            'email' => $this->providers->email((string) $payload['recipient'], (string) ($payload['subject'] ?? 'Farahna notification'), (string) $payload['message']),
            default => throw new RuntimeException('Unsupported provider channel: '.$channel),
        };

        return 'processed';
    }
}
