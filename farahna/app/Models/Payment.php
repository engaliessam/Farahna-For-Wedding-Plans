<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'booking_id', 'user_id', 'amount', 'currency', 'type',
        'provider', 'provider_ref', 'provider_transaction_id', 'amount_minor', 'status', 'idempotency_key', 'paid_at', 'meta',
    ];

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'meta' => 'array',
            'amount_minor' => 'integer',
        ];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function refunds()
    {
        return $this->hasMany(PaymentRefund::class);
    }
}
