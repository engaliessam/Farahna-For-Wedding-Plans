<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'last_sequence' => $this->last_sequence,
            'last_message_at' => $this->last_message_at,
            'unread_count' => (int) ($this->unread_count ?? 0),
            'booking' => $this->whenLoaded('booking', fn () => $this->booking ? [
                'id' => $this->booking->id,
                'reference' => $this->booking->reference,
                'status' => $this->booking->status,
                'event_date' => $this->booking->event_date?->toDateString(),
            ] : null),
            'participants' => $this->whenLoaded('activeParticipants', fn () => $this->activeParticipants->map(fn ($participant) => [
                'id' => $participant->id,
                'name' => $participant->name,
                'avatar_url' => $participant->avatar_url,
                'role' => $participant->role,
            ])->values()),
            'other_participant' => $this->when($this->relationLoaded('activeParticipants'), function () use ($request) {
                $participant = $this->activeParticipants->first(fn ($user) => $user->id !== $request->user()?->id);

                return $participant ? [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'avatar_url' => $participant->avatar_url,
                    'role' => $participant->role,
                ] : null;
            }),
            'latest_message' => $this->whenLoaded('latestMessage', fn () => $this->latestMessage
                ? (new MessageResource($this->latestMessage))->resolve($request)
                : null),
            'created_at' => $this->created_at,
        ];
    }
}
