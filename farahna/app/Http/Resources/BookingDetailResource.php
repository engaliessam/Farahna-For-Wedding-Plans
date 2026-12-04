<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class BookingDetailResource extends BookingResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'agreement' => [
                'terms_snapshot' => $this->terms_snapshot,
                'cancellation_policy_snapshot' => $this->cancellation_policy_snapshot,
                'snapshot_hash' => $this->snapshot_hash,
                'vendor_agreed_at' => $this->vendor_agreed_at,
                'customer_agreed_at' => $this->customer_agreed_at,
            ],
        ];
    }
}
