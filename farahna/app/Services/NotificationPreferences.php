<?php

namespace App\Services;

use App\Models\User;

final class NotificationPreferences
{
    /** @return array{email: bool, whatsapp: bool, sms: bool} */
    public function defaults(): array
    {
        $configured = (array) config('communications.notification_preferences', []);

        return [
            'email' => (bool) ($configured['email'] ?? true),
            'whatsapp' => (bool) ($configured['whatsapp'] ?? true),
            'sms' => (bool) ($configured['sms'] ?? false),
        ];
    }

    /** @return array{email: bool, whatsapp: bool, sms: bool} */
    public function for(?User $user): array
    {
        if (! $user) {
            return $this->defaults();
        }

        return [
            'email' => (bool) data_get($user->notification_preferences, 'email', $this->defaults()['email']),
            'whatsapp' => (bool) data_get($user->notification_preferences, 'whatsapp', $this->defaults()['whatsapp']),
            'sms' => (bool) data_get($user->notification_preferences, 'sms', $this->defaults()['sms']),
        ];
    }

    public function allows(?User $user, string $channel, string $classification = 'optional'): bool
    {
        // Security, legal, and transactional messages are required to complete or
        // protect an account/transaction. Optional activity respects the channel toggle.
        if (in_array($classification, ['security', 'transactional', 'legal'], true)) {
            return true;
        }

        return (bool) ($this->for($user)[$channel] ?? false);
    }
}
