<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    use HasFactory;

    protected $fillable = ['mediable_type', 'mediable_id', 'type', 'url', 'storage_disk', 'storage_path', 'mime_type', 'size_bytes', 'thumbnail_url', 'caption', 'alt_text', 'tag', 'is_cover', 'sort_order', 'width', 'height', 'duration_seconds', 'moderation_status'];

    protected function casts(): array
    {
        return [
            'is_cover' => 'boolean',
            'size_bytes' => 'integer',
        ];
    }

    public function mediable()
    {
        return $this->morphTo();
    }

    public function moderationActions()
    {
        return $this->morphMany(ModerationAction::class, 'subject');
    }
}
