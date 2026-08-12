<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportComment extends Model
{
    protected $fillable = ['support_ticket_id', 'author_id', 'body', 'internal'];

    protected function casts(): array
    {
        return ['internal' => 'boolean'];
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
