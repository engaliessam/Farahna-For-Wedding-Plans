<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactReveal extends Model
{
    protected $fillable = ['vendor_id', 'customer_id', 'booking_id', 'inquiry_id', 'channel', 'ip_address', 'user_agent', 'revealed_at'];

    protected function casts(): array
    {
        return ['revealed_at' => 'datetime'];
    }
}
