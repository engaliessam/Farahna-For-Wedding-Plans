<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorSubscription extends Model
{
    protected $hidden = ['provider_ref'];

    protected $fillable = ['vendor_id', 'subscription_plan_id', 'status', 'starts_at', 'ends_at', 'cancelled_at', 'auto_renew', 'cancel_at_period_end', 'last_payment_failed_at', 'provider', 'provider_ref', 'promotion_credits_remaining', 'price_snapshot', 'commission_rate_snapshot'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'auto_renew' => 'boolean', 'cancel_at_period_end' => 'boolean', 'last_payment_failed_at' => 'datetime', 'price_snapshot' => 'decimal:2', 'commission_rate_snapshot' => 'decimal:2'];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function orders()
    {
        return $this->hasMany(SubscriptionOrder::class);
    }
}
