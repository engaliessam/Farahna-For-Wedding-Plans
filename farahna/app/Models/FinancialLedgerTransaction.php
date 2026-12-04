<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class FinancialLedgerTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = ['public_id', 'booking_id', 'payment_id', 'payment_refund_id', 'type', 'idempotency_key', 'amount', 'currency', 'description', 'metadata', 'occurred_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'metadata' => 'array', 'occurred_at' => 'datetime', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Financial ledger transactions are immutable.'));
        static::deleting(fn () => throw new LogicException('Financial ledger transactions are immutable.'));
    }

    public function entries()
    {
        return $this->hasMany(FinancialLedgerEntry::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
