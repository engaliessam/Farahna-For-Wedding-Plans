<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inquiry extends Model
{
    use HasFactory;

    protected $fillable = ['reference', 'user_id', 'vendor_id', 'package_id', 'event_type', 'event_date', 'time_slot', 'guest_count', 'budget_min', 'budget_max', 'message', 'contact_phone', 'status', 'assigned_admin_id', 'source'];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'budget_min' => 'decimal:2',
            'budget_max' => 'decimal:2',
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

    public function booking()
    {
        return $this->hasOne(Booking::class);
    }
}
