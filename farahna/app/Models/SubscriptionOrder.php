<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionOrder extends Model
{
    protected $fillable = [
        'public_id', 'vendor_id', 'subscription_plan_id', 'vendor_subscription_id',
        'idempotency_key', 'kind', 'status', 'amount_minor', 'currency',
        'plan_code_snapshot', 'monthly_price_snapshot', 'commission_rate_snapshot',
        'promotion_credits_snapshot', 'media_limit_snapshot', 'features_snapshot',
        'provider', 'provider_ref', 'provider_transaction_id', 'provider_payload',
        'failure_reason', 'checkout_started_at', 'settled_at', 'failed_at', 'cancelled_at',
    ];

    protected $hidden = ['idempotency_key', 'provider_payload', 'failure_reason'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'monthly_price_snapshot' => 'decimal:2',
            'commission_rate_snapshot' => 'decimal:2',
            'promotion_credits_snapshot' => 'integer',
            'media_limit_snapshot' => 'integer',
            'features_snapshot' => 'array',
            'provider_payload' => 'array',
            'checkout_started_at' => 'datetime',
            'settled_at' => 'datetime',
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

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function subscription()
    {
        return $this->belongsTo(VendorSubscription::class, 'vendor_subscription_id');
    }

    public function invoice()
    {
        return $this->hasOne(SubscriptionInvoice::class);
    }
}
