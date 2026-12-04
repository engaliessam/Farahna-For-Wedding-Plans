<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicFoodBeverageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'price_per_person' => $this->price_per_person,
            'min_persons' => $this->min_persons,
            'menu_description' => $this->menu_description,
            'includes_soft_drinks' => (bool) $this->includes_soft_drinks,
            'includes_service' => (bool) $this->includes_service,
        ];
    }
}
