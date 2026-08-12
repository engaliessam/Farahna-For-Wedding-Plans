<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommissionAgreement extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'commission_rate', 'roi_threshold', 'roi_basis', 'cumulative_revenue', 'roi_reached', 'roi_reached_at', 'billing_active', 'effective_from'];

    protected function casts(): array
    {
        return [
            'roi_reached' => 'boolean',
            'billing_active' => 'boolean',
            'cumulative_revenue' => 'decimal:2',
            'roi_threshold' => 'decimal:2',
            'roi_reached_at' => 'datetime',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
