<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingDisputeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()?->role === 'admin';

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'reason' => $this->reason,
            'status' => $this->status,
            'description' => $this->description,
            'resolution' => $this->resolution,
            'resolution_notes' => $this->when($isAdmin, $this->resolution_notes),
            'resolved_at' => $this->resolved_at,
            'created_at' => $this->created_at,
            'opener' => $this->whenLoaded('opener', fn () => [
                'id' => $this->opener->id,
                'name' => $this->opener->name,
                'role' => $this->opener->role,
            ]),
            'resolver' => $this->when($isAdmin && $this->relationLoaded('resolver'), fn () => $this->resolver ? [
                'id' => $this->resolver->id,
                'name' => $this->resolver->name,
            ] : null),
            'booking' => $this->whenLoaded('booking', fn () => [
                'id' => $this->booking->id,
                'reference' => $this->booking->reference,
                'event_date' => $this->booking->event_date,
                'status' => $this->booking->status,
                'payment_status' => $this->booking->payment_status,
                'amount_paid' => (float) $this->booking->amount_paid,
                'amount_refunded' => (float) $this->booking->amount_refunded,
                'currency' => $this->booking->currency,
                'protection_status' => $this->booking->protection_status,
                'customer' => $this->booking->relationLoaded('user') ? [
                    'id' => $this->booking->user?->id,
                    'name' => $this->booking->user?->name,
                ] : null,
                'vendor' => $this->booking->relationLoaded('vendor') ? [
                    'id' => $this->booking->vendor?->id,
                    'name' => $this->booking->vendor?->business_name,
                ] : null,
            ]),
            'refunds' => RefundResource::collection($this->whenLoaded('refunds')),
            'evidence' => DisputeEvidenceResource::collection($this->whenLoaded('evidence')),
        ];
    }
}
