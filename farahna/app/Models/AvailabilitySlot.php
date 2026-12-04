<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AvailabilitySlot extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'date', 'time_slot', 'starts_at', 'ends_at', 'status', 'price_override', 'note'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'price_override' => 'decimal:2',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
