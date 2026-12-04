<?php

namespace App\Notifications;

use App\Notifications\Channels\OutboxDatabaseChannel;
use Illuminate\Notifications\Notification;

class MarketplaceActivity extends Notification
{
    public function __construct(
        private readonly string $kind,
        private readonly string $title,
        private readonly string $body,
        private readonly ?string $actionUrl = null,
        private readonly ?string $resourceType = null,
        private readonly int|string|null $resourceId = null,
        private readonly array $meta = [],
        private readonly string $classification = 'transactional',
        private readonly ?string $dedupeKey = null,
    ) {}

    public function via(object $notifiable): array
    {
        return [OutboxDatabaseChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return array_filter([
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'action_url' => $this->actionUrl,
            'resource_type' => $this->resourceType,
            'resource_id' => $this->resourceId,
            'meta' => $this->meta ?: null,
        ], static fn ($value) => $value !== null);
    }

    public function outboxClassification(): string
    {
        return $this->classification;
    }

    public function outboxDedupeKey(): ?string
    {
        return $this->dedupeKey;
    }
}
