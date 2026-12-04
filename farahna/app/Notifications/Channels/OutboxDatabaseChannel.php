<?php

namespace App\Notifications\Channels;

use App\Notifications\MarketplaceActivity;
use App\Services\TransactionalOutbox;
use Illuminate\Notifications\Notification;

final class OutboxDatabaseChannel
{
    public function __construct(private readonly TransactionalOutbox $outbox) {}

    public function send(object $notifiable, Notification $notification): mixed
    {
        if (! $notification instanceof MarketplaceActivity || ! method_exists($notifiable, 'getKey')) {
            return null;
        }

        return $this->outbox->databaseNotification(
            $notifiable,
            $notification->toArray($notifiable),
            $notification->outboxDedupeKey(),
            $notification->outboxClassification(),
        );
    }
}
