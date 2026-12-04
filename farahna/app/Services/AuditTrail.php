<?php

namespace App\Services;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditTrail
{
    public function record(
        string $action,
        ?Model $subject,
        ?Request $request = null,
        array $metadata = [],
        ?int $actorId = null,
    ): AuditEvent {
        return AuditEvent::create([
            'correlation_id' => (string) Str::uuid(),
            'actor_id' => $actorId ?? $request?->user()?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $this->sanitize($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }

    private function sanitize(array $metadata): array
    {
        foreach (['password', 'token', 'otp', 'secret', 'authorization', 'provider_payload'] as $key) {
            unset($metadata[$key]);
        }

        return $metadata;
    }
}
