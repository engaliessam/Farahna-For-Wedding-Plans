<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuspensionAppeal extends Model
{
    protected $fillable = ['account_suspension_id', 'body', 'status', 'decision_reason', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function suspension()
    {
        return $this->belongsTo(AccountSuspension::class, 'account_suspension_id');
    }
}
