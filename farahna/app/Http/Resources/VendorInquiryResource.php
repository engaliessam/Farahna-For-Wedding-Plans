<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VendorInquiryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $contactUnlocked = in_array($this->status, ['accepted', 'converted'], true);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'customer' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'package' => $this->whenLoaded('package', fn () => $this->package ? [
                'id' => $this->package->id,
                'name' => $this->package->name,
            ] : null),
            'event_type' => $this->event_type,
            'event_date' => optional($this->event_date)->toDateString(),
            'time_slot' => $this->time_slot,
            'guest_count' => $this->guest_count,
            'budget_min' => $this->budget_min,
            'budget_max' => $this->budget_max,
            'message' => $this->message,
            'status' => $this->status,
            'contact_phone' => $this->when($contactUnlocked, $this->contact_phone),
            'created_at' => $this->created_at,
        ];
    }
}
