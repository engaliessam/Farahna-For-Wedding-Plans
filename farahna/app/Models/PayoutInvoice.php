<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayoutInvoice extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'reference', 'period_start', 'period_end', 'total_commission', 'currency', 'status', 'issued_at', 'paid_at'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'total_commission' => 'decimal:2',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function records()
    {
        return $this->hasMany(CommissionRecord::class, 'invoice_id');
    }
}
