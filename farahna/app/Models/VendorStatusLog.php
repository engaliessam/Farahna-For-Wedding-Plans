<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorStatusLog extends Model
{
    use HasFactory;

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
