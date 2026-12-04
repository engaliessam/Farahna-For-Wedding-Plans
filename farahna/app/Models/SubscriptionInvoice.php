<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionInvoice extends Model
{
    protected $fillable = [
        'public_id', 'number', 'subscription_order_id', 'vendor_id', 'subscription_plan_id',
        'vendor_subscription_id', 'status', 'amount_minor', 'currency', 'period_starts_at',
        'period_ends_at', 'issued_at', 'due_at', 'paid_at', 'failed_at', 'voided_at',
        'provider', 'provider_ref',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function order()
    {
        return $this->belongsTo(SubscriptionOrder::class, 'subscription_order_id');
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
}
