<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    protected $fillable = ['reference', 'requester_id', 'assignee_id', 'booking_id', 'category', 'priority', 'status', 'subject', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function comments()
    {
        return $this->hasMany(SupportComment::class);
    }

    public function latestComment()
    {
        return $this->hasOne(SupportComment::class)->latestOfMany();
    }

    public function latestPublicComment()
    {
        return $this->hasOne(SupportComment::class)->where('internal', false)->latestOfMany();
    }
}
