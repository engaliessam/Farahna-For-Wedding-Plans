<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'vendor_id', 'booking_id', 'review_eligibility_id', 'rating', 'rating_service', 'rating_value', 'rating_quality', 'rating_punctuality', 'title', 'comment', 'response', 'responded_at', 'is_verified', 'is_published', 'helpful_count'];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'is_published' => 'boolean',
            'responded_at' => 'datetime',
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

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function eligibility()
    {
        return $this->belongsTo(ReviewEligibility::class, 'review_eligibility_id');
    }

    public function moderationActions()
    {
        return $this->morphMany(ModerationAction::class, 'subject');
    }
}
