<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewEligibilityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'eligible_at' => $this->eligible_at,
            'consumed_at' => $this->consumed_at,
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->business_name,
                'slug' => $this->vendor->slug,
            ]),
            'booking' => $this->whenLoaded('booking', fn () => [
                'id' => $this->booking->id,
                'reference' => $this->booking->reference,
                'event_date' => optional($this->booking->event_date)->toDateString(),
                'status' => $this->booking->status,
            ]),
            'review' => $this->whenLoaded('review', fn () => $this->review
                ? (new ReviewResource($this->review))->resolve($request)
                : null),
        ];
    }
}
