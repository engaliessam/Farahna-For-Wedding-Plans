<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Amenity extends Model
{
    use HasFactory;

    protected $fillable = ['name_en', 'name_ar', 'group', 'applies_to', 'icon'];

    public function venues()
    {
        return $this->belongsToMany(Venue::class, 'venue_amenities')->withPivot('value', 'quantity');
    }
}
