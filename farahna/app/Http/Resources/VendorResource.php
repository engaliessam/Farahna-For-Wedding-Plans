<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VendorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->category?->slug,
            'business_name' => $this->business_name,
            'slug' => $this->slug,
            'tagline' => $this->tagline,
            'area' => $this->area?->name_en,
            'governorate' => $this->whenLoaded('area', fn () => $this->area->city?->governorate?->name_en),
            'rating' => (float) $this->avg_rating,
            'reviews_count' => $this->reviews_count,
            'is_verified' => $this->verification_status === 'verified',
            'is_featured' => (bool) $this->is_featured,
            'is_sponsored' => (bool) ($this->is_sponsored ?? false),
            'sponsorship_label' => ($this->is_sponsored ?? false) ? 'Sponsored' : null,
            'price_from' => $this->min_price,
            'price_to' => $this->max_price,
            'currency' => $this->currency,
            'cover_image_url' => $this->cover_image_url,
            'distance_km' => $this->when(isset($this->distance_m), fn () => round($this->distance_m / 1000, 1)),

            'venue' => new VenueResource($this->whenLoaded('venue')),
            'fnb' => $this->when($this->relationLoaded('venue') && $this->venue, fn () => $this->venue?->fnbPackages),
            'packages' => $this->whenLoaded('packages'),
            'services' => $this->whenLoaded('services'),
            'media' => $this->whenLoaded('media'),
            'reviews' => $this->whenLoaded('reviews'),
        ];
    }
}
