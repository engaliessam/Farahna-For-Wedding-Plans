<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorStatusLog extends Model
{
    use HasFactory;

    /** Status history is append-only and its table intentionally has no updated_at column. */
    public const UPDATED_AT = null;

    protected $fillable = ['vendor_id', 'changed_by', 'from_status', 'to_status', 'reason'];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
