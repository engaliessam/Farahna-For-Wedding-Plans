<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class FinancialLedgerEntry extends Model
{
    public $timestamps = false;

    protected $fillable = ['financial_ledger_transaction_id', 'vendor_id', 'account', 'debit', 'credit'];

    protected function casts(): array
    {
        return ['debit' => 'decimal:2', 'credit' => 'decimal:2', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Financial ledger entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Financial ledger entries are immutable.'));
    }

    public function transaction()
    {
        return $this->belongsTo(FinancialLedgerTransaction::class, 'financial_ledger_transaction_id');
    }
}
