<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModerationAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'moderator_id', 'subject_type', 'subject_id', 'action', 'from_status',
        'to_status', 'reason', 'metadata', 'created_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function moderator()
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }
}
