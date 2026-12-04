<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupportTicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $latest = $this->relationLoaded('latestPublicComment')
            ? $this->latestPublicComment
            : ($this->relationLoaded('latestComment') ? $this->latestComment : null);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'category' => $this->category,
            'priority' => $this->priority,
            'status' => $this->status,
            'subject' => $this->subject,
            'resolved_at' => $this->resolved_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'comments_count' => $this->whenCounted('comments'),
            'requester' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
                'role' => $this->requester->role,
            ]),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ] : null),
            'booking' => $this->whenLoaded('booking', fn () => $this->booking ? [
                'id' => $this->booking->id,
                'reference' => $this->booking->reference,
            ] : null),
            'latest_comment' => $this->when($latest !== null, fn () => (new SupportCommentResource($latest))->resolve($request)),
        ];
    }
}
