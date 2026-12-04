<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentRefund extends Model
{
    protected $hidden = ['provider_ref', 'request_key', 'meta', 'failure_reason'];

    protected $fillable = ['payment_id', 'provider_ref', 'request_key', 'requested_by', 'booking_dispute_id', 'amount_minor', 'currency', 'status', 'reason', 'failure_reason', 'meta', 'requested_at', 'refunded_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'meta' => 'array', 'requested_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function dispute()
    {
        return $this->belongsTo(BookingDispute::class, 'booking_dispute_id');
    }
}
