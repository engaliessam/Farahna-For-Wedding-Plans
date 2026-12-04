<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inquiry extends Model
{
    use HasFactory;

    protected $fillable = ['reference', 'user_id', 'vendor_id', 'package_id', 'event_type', 'event_date', 'time_slot', 'guest_count', 'budget_min', 'budget_max', 'message', 'contact_phone', 'contact_consent_at', 'contact_consent_version', 'contact_consent_purpose', 'status', 'assigned_admin_id', 'source', 'idempotency_key', 'request_hash'];

    protected $hidden = ['idempotency_key', 'request_hash'];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'contact_consent_at' => 'datetime',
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

    public function quote()
    {
        return $this->hasOne(Quote::class);
    }
}
