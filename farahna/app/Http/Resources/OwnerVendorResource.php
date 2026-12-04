<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OwnerVendorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'business_name' => $this->business_name,
            'slug' => $this->slug,
            'tagline' => $this->tagline,
            'description' => $this->description,
            'address_line' => $this->address_line,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
            'website' => $this->website,
            'instagram' => $this->instagram,
            'area_id' => $this->area_id,
            'area' => $this->whenLoaded('area', fn () => [
                'id' => $this->area->id,
                'name_en' => $this->area->name_en,
                'name_ar' => $this->area->name_ar,
            ]),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'slug' => $this->category->slug,
                'name_en' => $this->category->name_en,
                'name_ar' => $this->category->name_ar,
            ]),
            'status' => $this->status,
            'verification_status' => $this->verification_status,
            'is_featured' => (bool) $this->is_featured,
            'min_price' => $this->min_price,
            'max_price' => $this->max_price,
            'currency' => $this->currency,
            'profile_completeness' => $this->profile_completeness,
            'published_at' => $this->published_at,
        ];
    }
}
