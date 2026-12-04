<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => round($this->amount_minor / 100, 2),
            'currency' => $this->currency,
            'status' => $this->status,
            'requested_at' => $this->requested_at,
            'refunded_at' => $this->refunded_at,
        ];
    }
}
