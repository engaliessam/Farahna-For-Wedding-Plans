<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OwnerMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'content_url' => route('media.owner-content', $this->resource),
            'thumbnail_url' => $this->thumbnail_url,
            'caption' => $this->caption,
            'alt_text' => $this->alt_text,
            'tag' => $this->tag,
            'is_cover' => (bool) $this->is_cover,
            'sort_order' => (int) $this->sort_order,
            'width' => $this->width,
            'height' => $this->height,
            'duration_seconds' => $this->duration_seconds,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'moderation_status' => $this->moderation_status,
            'vendor' => $this->whenLoaded('mediable', fn () => [
                'id' => $this->mediable?->id,
                'business_name' => $this->mediable?->business_name,
                'status' => $this->mediable?->status,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
