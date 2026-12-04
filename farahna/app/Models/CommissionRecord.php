<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommissionRecord extends Model
{
    use HasFactory;

    protected $fillable = ['booking_id', 'vendor_id', 'booking_amount', 'commission_rate', 'commission_amount', 'is_billable', 'roi_applied', 'status', 'billing_month', 'invoice_id'];

    protected function casts(): array
    {
        return [
            'is_billable' => 'boolean',
            'roi_applied' => 'boolean',
            'commission_amount' => 'decimal:2',
        ];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function invoice()
    {
        return $this->belongsTo(PayoutInvoice::class);
    }
}
