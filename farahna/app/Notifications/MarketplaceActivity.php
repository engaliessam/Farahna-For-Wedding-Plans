<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MarketplaceActivity extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $kind,
        private readonly string $title,
        private readonly string $body,
        private readonly ?string $actionUrl = null,
        private readonly ?string $resourceType = null,
        private readonly int|string|null $resourceId = null,
        private readonly array $meta = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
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
}
