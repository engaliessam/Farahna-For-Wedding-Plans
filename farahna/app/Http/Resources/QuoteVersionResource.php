<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuoteVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'version' => (int) $this->version,
            'package_id' => $this->package_id,
            'event_date' => optional($this->event_date)->toDateString(),
            'time_slot' => $this->time_slot,
            'starts_at' => $this->starts_at ? substr($this->starts_at, 0, 5) : null,
            'ends_at' => $this->ends_at ? substr($this->ends_at, 0, 5) : null,
            'guest_count' => $this->guest_count,
            'total_amount' => $this->total_amount,
            'deposit_amount' => $this->deposit_amount,
            'currency' => $this->currency,
            'terms_snapshot' => $this->terms_snapshot,
            'valid_until' => $this->valid_until,
            'sent_at' => $this->sent_at,
            'accepted_at' => $this->accepted_at,
        ];
    }
}
