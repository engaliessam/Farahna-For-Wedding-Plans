<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'base_price' => $this->base_price,
            'price_type' => $this->price_type,
            'duration_minutes' => $this->duration_minutes,
            'is_addon' => (bool) $this->is_addon,
        ];
    }
}
