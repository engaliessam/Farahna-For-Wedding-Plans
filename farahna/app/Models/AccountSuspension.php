<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountSuspension extends Model
{
    protected $fillable = [
        'user_id', 'suspended_by', 'reason', 'appeal_token_hash',
        'appeal_token_expires_at', 'appeal_token_consumed_at', 'vendor_status_snapshot',
        'status', 'lifted_at', 'lifted_by',
    ];

    protected function casts(): array
    {
        return [
            'lifted_at' => 'datetime',
            'appeal_token_expires_at' => 'datetime',
            'appeal_token_consumed_at' => 'datetime',
            'vendor_status_snapshot' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function appeal()
    {
        return $this->hasOne(SuspensionAppeal::class);
    }
}
