<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = ['reference', 'inquiry_id', 'quote_version_id', 'availability_hold_id', 'user_id', 'vendor_id', 'package_id', 'event_type', 'event_date', 'time_slot', 'starts_at', 'ends_at', 'guest_count', 'total_amount', 'deposit_amount', 'amount_paid', 'amount_refunded', 'currency', 'status', 'payment_status', 'commission_rate', 'commission_amount', 'platform_fee_amount', 'vendor_payout_amount', 'protection_status', 'payout_available_at', 'payout_released_at', 'terms_snapshot', 'cancellation_policy_snapshot', 'snapshot_hash', 'vendor_agreed_at', 'customer_agreed_at', 'confirmed_at', 'cancelled_at', 'cancellation_reason'];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'total_amount' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'amount_refunded' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'platform_fee_amount' => 'decimal:2',
            'vendor_payout_amount' => 'decimal:2',
            'payout_available_at' => 'datetime',
            'payout_released_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'terms_snapshot' => 'array',
            'cancellation_policy_snapshot' => 'array',
            'vendor_agreed_at' => 'datetime',
            'customer_agreed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function commissionRecord()
    {
        return $this->hasOne(CommissionRecord::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function disputes()
    {
        return $this->hasMany(BookingDispute::class);
    }

    public function conversation()
    {
        return $this->hasOne(Conversation::class);
    }

    public function quoteVersion()
    {
        return $this->belongsTo(QuoteVersion::class);
    }

    public function availabilityHold()
    {
        return $this->belongsTo(AvailabilityHold::class);
    }
}
