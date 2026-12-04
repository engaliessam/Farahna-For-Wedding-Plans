<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VenueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'total_area_sqm' => $this->total_area_sqm,
            'indoor_area_sqm' => $this->indoor_area_sqm,
            'outdoor_area_sqm' => $this->outdoor_area_sqm,
            'seated_capacity' => $this->seated_capacity,
            'standing_capacity' => $this->standing_capacity,
            'min_capacity' => $this->min_capacity,
            'setting_type' => $this->setting_type,
            'has_outdoor' => (bool) $this->has_outdoor,
            'daytime_available' => (bool) $this->daytime_available,
            'evening_available' => (bool) $this->evening_available,
            'availability_status' => $this->availability_status,
            'chairs_count' => $this->chairs_count,
            'tables_count' => $this->tables_count,
            'furniture_style' => $this->furniture_style,
            'lighting_options' => is_array($this->lighting_options)
                ? $this->lighting_options
                : ($this->lighting_options ? explode(',', $this->lighting_options) : []),
            'has_stage' => (bool) $this->has_stage,
            'has_sound_system' => (bool) $this->has_sound_system,
            'has_bridal_suite' => (bool) $this->has_bridal_suite,
            'air_conditioned' => (bool) $this->air_conditioned,
            'generator_backup' => (bool) $this->generator_backup,
            'parking_capacity' => $this->parking_capacity,
            'valet_parking' => (bool) $this->valet_parking,
            'catering_type' => $this->catering_type,
            'serves_alcohol' => (bool) $this->serves_alcohol,
            'amenities' => $this->whenLoaded('amenities', fn () => $this->amenities->map(fn ($amenity) => [
                'id' => $amenity->id,
                'name_en' => $amenity->name_en,
                'name_ar' => $amenity->name_ar,
                'group' => $amenity->group,
                'icon' => $amenity->icon,
                'value' => $amenity->pivot?->value,
            ])),
        ];
    }
}
