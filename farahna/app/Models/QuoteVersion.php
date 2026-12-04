<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteVersion extends Model
{
    protected $hidden = ['payload_hash', 'created_by', 'accepted_by'];

    protected $fillable = [
        'quote_id', 'version', 'package_id', 'created_by', 'event_date', 'time_slot', 'starts_at', 'ends_at',
        'guest_count', 'total_amount', 'deposit_amount', 'currency', 'terms_snapshot',
        'payload_hash', 'valid_until', 'sent_at', 'accepted_at', 'accepted_by',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date', 'total_amount' => 'decimal:2', 'deposit_amount' => 'decimal:2',
            'terms_snapshot' => 'array', 'valid_until' => 'datetime', 'sent_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function hold()
    {
        return $this->hasOne(AvailabilityHold::class);
    }

    public function booking()
    {
        return $this->hasOne(Booking::class);
    }
}
