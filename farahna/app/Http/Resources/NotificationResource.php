<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'data' => array_filter([
                'kind' => data_get($this->data, 'kind'),
                'title' => data_get($this->data, 'title'),
                'body' => data_get($this->data, 'body'),
                'action_url' => data_get($this->data, 'action_url'),
                'resource_type' => data_get($this->data, 'resource_type'),
                'resource_id' => data_get($this->data, 'resource_id'),
                'meta' => data_get($this->data, 'meta'),
            ], static fn ($value) => $value !== null),
            'unread' => $this->read_at === null,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
