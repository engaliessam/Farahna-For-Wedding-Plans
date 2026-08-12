<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'managed_by', 'type', 'title', 'description', 'status', 'start_date', 'end_date', 'cost', 'result_metric'];

    protected function casts(): array
    {
        return [
            'result_metric' => 'array',
            'cost' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'managed_by');
    }
}
