<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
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
            'total_amount' => $this->total_amount,
            'deposit_amount' => $this->deposit_amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'commission_rate' => $this->commission_rate,
            'commission_amount' => $this->commission_amount,
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->business_name,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
