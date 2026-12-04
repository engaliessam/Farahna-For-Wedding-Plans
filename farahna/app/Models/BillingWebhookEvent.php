<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingWebhookEvent extends Model
{
    protected $fillable = [
        'provider', 'provider_event_id', 'event_type', 'order_type', 'order_id',
        'payload_hash', 'signature_valid', 'payload', 'status', 'failure_reason', 'processed_at',
    ];

    protected $hidden = ['payload', 'failure_reason'];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
