<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingDispute extends Model
{
    protected $fillable = ['reference', 'booking_id', 'opened_by', 'resolved_by', 'reason', 'status', 'description', 'evidence_media_ids', 'resolution', 'resolution_notes', 'resolved_at'];

    protected function casts(): array
    {
        return ['evidence_media_ids' => 'array', 'resolved_at' => 'datetime'];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function refunds()
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function opener()
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function evidence()
    {
        return $this->hasMany(DisputeEvidence::class);
    }
}
