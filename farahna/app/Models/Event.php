<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    public const UPDATED_AT = null; // append-only; created_at only

    protected $fillable = ['name', 'session_id', 'user_id', 'vendor_id', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
