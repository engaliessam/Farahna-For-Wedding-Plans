<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AvailabilityHold extends Model
{
    protected $fillable = ['public_id', 'vendor_id', 'quote_version_id', 'customer_id', 'event_date', 'time_slot', 'starts_at', 'ends_at', 'status', 'expires_at', 'converted_at'];

    protected function casts(): array
    {
        return ['event_date' => 'date', 'expires_at' => 'datetime', 'converted_at' => 'datetime'];
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'active')->where('expires_at', '>', now());
    }

    public function quoteVersion()
    {
        return $this->belongsTo(QuoteVersion::class);
    }

    public function booking()
    {
        return $this->hasOne(Booking::class);
    }
}
