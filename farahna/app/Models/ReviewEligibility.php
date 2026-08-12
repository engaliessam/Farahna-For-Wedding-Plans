<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewEligibility extends Model
{
    protected $fillable = ['booking_id', 'reviewer_id', 'vendor_id', 'eligible_at', 'consumed_at'];

    protected function casts(): array
    {
        return ['eligible_at' => 'datetime', 'consumed_at' => 'datetime'];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
