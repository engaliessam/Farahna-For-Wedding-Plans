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
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->business_name,
                'slug' => $this->vendor->slug,
            ]),
            'customer' => $this->when(
                $request->user()?->role === 'vendor',
                fn () => $this->whenLoaded('user', fn () => [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                ])
            ),
            'package' => $this->whenLoaded('package', fn () => $this->package ? [
                'id' => $this->package->id,
                'name' => $this->package->name,
            ] : null),
            'event_type' => $this->event_type,
            'event_date' => optional($this->event_date)->toDateString(),
            'time_slot' => $this->time_slot,
            'starts_at' => $this->starts_at ? substr($this->starts_at, 0, 5) : null,
            'ends_at' => $this->ends_at ? substr($this->ends_at, 0, 5) : null,
            'guest_count' => $this->guest_count,
            'total_amount' => $this->total_amount,
            'deposit_amount' => $this->deposit_amount,
            'amount_paid' => $this->amount_paid,
            'amount_refunded' => $this->amount_refunded,
            'currency' => $this->currency,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'protection_status' => $this->protection_status,
            'confirmed_at' => $this->confirmed_at,
            'cancelled_at' => $this->cancelled_at,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at,
        ];
    }
}
