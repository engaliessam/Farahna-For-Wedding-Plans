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
            'helpful_count' => $this->helpful_count,
            'author' => $this->whenLoaded('user', fn () => $this->user->name),
            'created_at' => $this->created_at,
        ];
    }
}
