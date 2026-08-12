<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountSuspension extends Model
{
    protected $fillable = ['user_id', 'suspended_by', 'reason', 'appeal_token_hash', 'status', 'lifted_at', 'lifted_by'];

    protected function casts(): array
    {
        return ['lifted_at' => 'datetime'];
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
