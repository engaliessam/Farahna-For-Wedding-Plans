<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InquiryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'event_type' => $this->event_type,
            'event_date' => optional($this->event_date)->toDateString(),
            'time_slot' => $this->time_slot,
            'guest_count' => $this->guest_count,
            'status' => $this->status,
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->business_name,
                'slug' => $this->vendor->slug,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
