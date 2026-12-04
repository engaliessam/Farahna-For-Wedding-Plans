<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VendorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $publicMedia = null;
        if ($this->relationLoaded('media')) {
            $publicMedia = $this->media;
        } elseif ($this->relationLoaded('approvedCoverMedia') && $this->relationLoaded('approvedFallbackMedia')) {
            $cover = $this->approvedCoverMedia ?? $this->approvedFallbackMedia;
            $publicMedia = collect($cover ? [$cover] : []);
        }

        return [
            'id' => $this->id,
            'type' => $this->category?->slug,
            'business_name' => $this->business_name,
            'slug' => $this->slug,
            'tagline' => $this->tagline,
            'description' => $this->when(
                $this->relationLoaded('packages') || $this->relationLoaded('services') || $this->relationLoaded('venue'),
                $this->description,
            ),
            'experience_years' => $this->experience_years,
            'area' => $this->area?->name_en,
            'area_ar' => $this->area?->name_ar,
            'area_id' => $this->area_id,
            'governorate' => $this->whenLoaded('area', fn () => $this->area->city?->governorate?->name_en),
            'governorate_ar' => $this->whenLoaded('area', fn () => $this->area->city?->governorate?->name_ar),
            // Exact pin when the vendor set one, otherwise the district centre,
            // so the map never falls back to another city.
            'latitude' => $this->latitude !== null ? (float) $this->latitude : ($this->area?->latitude !== null ? (float) $this->area->latitude : null),
            'longitude' => $this->longitude !== null ? (float) $this->longitude : ($this->area?->longitude !== null ? (float) $this->area->longitude : null),
            'location_is_exact' => $this->latitude !== null && $this->longitude !== null,
            'rating' => (float) $this->avg_rating,
            'reviews_count' => $this->reviews_count,
            'is_verified' => $this->verification_status === 'verified',
            'is_featured' => (bool) $this->is_featured,
            'is_sponsored' => (bool) ($this->is_sponsored ?? false),
            'sponsorship_label' => ($this->is_sponsored ?? false) ? 'Sponsored' : null,
            'price_from' => $this->min_price,
            'price_to' => $this->max_price,
            'currency' => $this->currency,
            'cover_image_url' => $this->when($publicMedia !== null, function () use ($publicMedia) {
                $cover = $publicMedia->firstWhere('is_cover', true) ?? $publicMedia->first();

                return $cover ? route('media.public-content', $cover) : null;
            }),
            'distance_km' => $this->when(
                isset($this->distance_m_squared),
                fn () => round(sqrt(max(0, (float) $this->distance_m_squared)) / 1000, 1),
            ),

            'venue' => new VenueResource($this->whenLoaded('venue')),
            'fnb' => $this->relationLoaded('venue') && $this->venue && $this->venue->relationLoaded('fnbPackages')
                ? PublicFoodBeverageResource::collection($this->venue->fnbPackages)
                : [],
            'packages' => PublicPackageResource::collection($this->whenLoaded('packages')),
            'services' => PublicServiceResource::collection($this->whenLoaded('services')),
            'media' => $this->when($publicMedia !== null, fn () => PublicMediaResource::collection($publicMedia)),
            'reviews' => ReviewResource::collection($this->whenLoaded('reviews')),
        ];
    }
}
