<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = ['code', 'name', 'monthly_price', 'commission_rate', 'promotion_credits', 'media_limit', 'analytics_enabled', 'priority_support', 'is_active', 'sort_order', 'features'];

    protected function casts(): array
    {
        return ['monthly_price' => 'decimal:2', 'commission_rate' => 'decimal:2', 'analytics_enabled' => 'boolean', 'priority_support' => 'boolean', 'is_active' => 'boolean', 'features' => 'array'];
    }
}
