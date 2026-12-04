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
            'quote' => $this->whenLoaded('quote', fn () => $this->quote ? [
                'id' => $this->quote->id,
                'status' => $this->quote->status,
                'latest_version' => $this->quote->relationLoaded('latestVersion') && $this->quote->latestVersion ? [
                    'id' => $this->quote->latestVersion->id,
                    'version' => (int) $this->quote->latestVersion->version,
                    'event_date' => optional($this->quote->latestVersion->event_date)->toDateString(),
                    'time_slot' => $this->quote->latestVersion->time_slot,
                    'starts_at' => $this->quote->latestVersion->starts_at ? substr($this->quote->latestVersion->starts_at, 0, 5) : null,
                    'ends_at' => $this->quote->latestVersion->ends_at ? substr($this->quote->latestVersion->ends_at, 0, 5) : null,
                    'guest_count' => $this->quote->latestVersion->guest_count,
                    'total_amount' => $this->quote->latestVersion->total_amount,
                    'deposit_amount' => $this->quote->latestVersion->deposit_amount,
                    'currency' => $this->quote->latestVersion->currency,
                    'terms_snapshot' => $this->quote->latestVersion->terms_snapshot,
                    'valid_until' => $this->quote->latestVersion->valid_until,
                    'sent_at' => $this->quote->latestVersion->sent_at,
                    'accepted_at' => $this->quote->latestVersion->accepted_at,
                ] : null,
            ] : null),
            'created_at' => $this->created_at,
        ];
    }
}
