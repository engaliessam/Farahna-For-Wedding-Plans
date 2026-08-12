<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Area extends Model
{
    use HasFactory;

    protected $fillable = ['city_id', 'name_en', 'name_ar', 'slug', 'latitude', 'longitude', 'is_active'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function vendors()
    {
        return $this->hasMany(Vendor::class);
    }
}
