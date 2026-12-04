<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionOrder extends Model
{
    protected $fillable = [
        'public_id', 'vendor_id', 'vendor_subscription_id', 'idempotency_key', 'funding_type',
        'status', 'placement', 'starts_at', 'ends_at', 'days', 'amount_minor', 'currency',
        'provider', 'provider_ref', 'provider_transaction_id', 'provider_payload', 'failure_reason',
        'checkout_started_at', 'paid_at', 'submitted_at', 'consumed_at', 'released_at',
        'failed_at', 'cancelled_at',
    ];

    protected $hidden = ['idempotency_key', 'provider_payload', 'failure_reason'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'days' => 'integer',
            'amount_minor' => 'integer',
            'provider_payload' => 'array',
            'checkout_started_at' => 'datetime',
            'paid_at' => 'datetime',
            'submitted_at' => 'datetime',
            'consumed_at' => 'datetime',
            'released_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function subscription()
    {
        return $this->belongsTo(VendorSubscription::class, 'vendor_subscription_id');
    }

    public function promotedListing()
    {
        return $this->hasOne(PromotedListing::class);
    }
}
