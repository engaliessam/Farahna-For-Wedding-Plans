<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $fillable = ['booking_id', 'last_sequence', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_sequence' => 'integer', 'last_message_at' => 'datetime'];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function participants()
    {
        return $this->belongsToMany(User::class, 'conversation_participants')->withPivot(['last_read_sequence', 'left_at'])->withTimestamps();
    }

    public function activeParticipants()
    {
        return $this->participants()->wherePivotNull('left_at');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage()
    {
        return $this->hasOne(Message::class)->ofMany('sequence', 'max');
    }
}
