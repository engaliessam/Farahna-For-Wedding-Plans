<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FoodBeveragePackage extends Model
{
    use HasFactory;

    protected $fillable = ['venue_id', 'name', 'type', 'price_per_person', 'min_persons', 'menu_description', 'includes_soft_drinks', 'includes_service', 'is_active'];

    protected function casts(): array
    {
        return [
            'price_per_person' => 'decimal:2',
        ];
    }

    public function venue()
    {
        return $this->belongsTo(Venue::class);
    }
}
