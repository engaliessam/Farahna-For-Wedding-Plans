<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PromotedListing extends Model
{
    protected $fillable = ['vendor_id', 'vendor_subscription_id', 'promotion_order_id', 'placement', 'status', 'starts_at', 'ends_at', 'total_price', 'used_plan_credit', 'label', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'total_price' => 'decimal:2', 'used_plan_credit' => 'boolean', 'approved_at' => 'datetime'];
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'active')->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function subscription()
    {
        return $this->belongsTo(VendorSubscription::class, 'vendor_subscription_id');
    }

    public function order()
    {
        return $this->belongsTo(PromotionOrder::class, 'promotion_order_id');
    }
}
