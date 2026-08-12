<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Venue extends Model
{
    use HasFactory;

    protected $fillable = ['vendor_id', 'total_area_sqm', 'indoor_area_sqm', 'outdoor_area_sqm', 'seated_capacity', 'standing_capacity', 'min_capacity', 'setting_type', 'has_indoor', 'has_outdoor', 'daytime_available', 'evening_available', 'availability_status', 'chairs_count', 'tables_count', 'furniture_style', 'lighting_options', 'has_stage', 'has_sound_system', 'has_bridal_suite', 'air_conditioned', 'generator_backup', 'parking_capacity', 'valet_parking', 'catering_type', 'serves_alcohol'];

    protected function casts(): array
    {
        return [
            'daytime_available' => 'boolean',
            'evening_available' => 'boolean',
            'serves_alcohol' => 'boolean',
            'lighting_options' => 'array',
        ];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function fnbPackages()
    {
        return $this->hasMany(FoodBeveragePackage::class);
    }

    public function amenities()
    {
        return $this->belongsToMany(Amenity::class, 'venue_amenities')->withPivot('value', 'quantity');
    }
}
