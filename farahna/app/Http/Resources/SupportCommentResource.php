<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupportCommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = $request->user()?->hasCapability('support.manage') ?? false;

        return [
            'id' => $this->id,
            'body' => $this->body,
            'internal' => $this->when($staff, (bool) $this->internal),
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author->id,
                'name' => $this->author->name,
                'role' => $this->author->role,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
