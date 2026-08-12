<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'name', 'tier_level', 'description', 'price', 'price_type', 'currency', 'capacity_included', 'duration_hours', 'time_slot', 'day_type', 'inclusions', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'inclusions' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function services()
    {
        return $this->belongsToMany(Service::class, 'package_services')->withPivot('value', 'quantity');
    }
}
