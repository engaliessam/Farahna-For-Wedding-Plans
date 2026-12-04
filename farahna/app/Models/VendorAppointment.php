<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorAppointment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'vendor_id', 'title', 'client_name', 'client_phone', 'date', 'time_slot',
        'starts_at', 'ends_at', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
