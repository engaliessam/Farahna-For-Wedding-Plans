<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'sender_id', 'client_id', 'sequence', 'body', 'edited_at'];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'edited_at' => 'datetime'];
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
