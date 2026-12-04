<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'tier_level' => (int) $this->tier_level,
            'description' => $this->description,
            'price' => $this->price,
            'price_type' => $this->price_type,
            'currency' => $this->currency,
            'capacity_included' => $this->capacity_included,
            'duration_hours' => $this->duration_hours,
            'time_slot' => $this->time_slot,
            'day_type' => $this->day_type,
            'inclusions' => $this->inclusions ?? [],
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
