<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthUserResource extends JsonResource
{
    /**
     * Return the intentionally small, stable representation used by auth APIs.
     * Sensitive model attributes never become part of this contract by accident.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'locale' => $this->locale,
            'avatar_url' => $this->avatar_url,
            'status' => $this->status,
            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone_verified_at !== null,
            'capabilities' => $this->capabilities ?? [],
            'notification_preferences' => $this->resolvedNotificationPreferences(),
        ];
    }
}
