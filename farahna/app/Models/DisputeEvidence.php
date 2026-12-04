<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisputeEvidence extends Model
{
    protected $fillable = [
        'booking_dispute_id', 'uploaded_by', 'storage_disk', 'storage_path',
        'original_name', 'mime_type', 'size_bytes', 'sha256', 'scan_status',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function dispute()
    {
        return $this->belongsTo(BookingDispute::class, 'booking_dispute_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
