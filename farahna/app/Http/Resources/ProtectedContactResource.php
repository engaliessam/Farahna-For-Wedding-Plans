<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProtectedContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $channel = (string) $this->resource['channel'];

        return [
            'channel' => $channel,
            $channel => $this->resource['value'],
            'revealed_at' => $this->resource['revealed_at'],
        ];
    }
}
