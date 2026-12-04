<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'content_url' => route('media.public-content', $this->resource),
            'thumbnail_url' => $this->thumbnail_url,
            'caption' => $this->caption,
            'alt_text' => $this->alt_text,
            'tag' => $this->tag,
            'is_cover' => (bool) $this->is_cover,
            'sort_order' => (int) $this->sort_order,
            'width' => $this->width,
            'height' => $this->height,
            'duration_seconds' => $this->duration_seconds,
        ];
    }
}
