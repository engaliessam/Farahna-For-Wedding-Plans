<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'name', 'description', 'base_price', 'price_type', 'duration_minutes', 'is_addon', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function packages()
    {
        return $this->belongsToMany(Package::class, 'package_services')->withPivot('value', 'quantity');
    }
}
