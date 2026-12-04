<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'rating_service' => $this->rating_service,
            'rating_value' => $this->rating_value,
            'rating_quality' => $this->rating_quality,
            'rating_punctuality' => $this->rating_punctuality,
            'title' => $this->title,
            'comment' => $this->comment,
            'response' => $this->response,
            'is_verified' => (bool) $this->is_verified,
            'is_published' => $this->when($request->user() !== null, (bool) $this->is_published),
            'helpful_count' => $this->helpful_count,
            'author' => $this->whenLoaded('user', fn () => $this->user->name),
            // Kept for the existing public Vue contract while clients migrate to `author`.
            'name' => $this->whenLoaded('user', fn () => $this->user->name),
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->business_name,
            ]),
            'booking' => $this->whenLoaded('booking', fn () => $this->booking ? [
                'id' => $this->booking->id,
                'reference' => $this->booking->reference,
                'event_date' => $this->booking->event_date,
            ] : null),
            'risk' => $this->when($this->resource->getAttribute('ai_risk') !== null, fn () => $this->resource->getAttribute('ai_risk')),
            'created_at' => $this->created_at,
        ];
    }
}
