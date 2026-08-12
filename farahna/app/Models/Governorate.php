<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Governorate extends Model
{
    use HasFactory;

    protected $fillable = ['name_en', 'name_ar', 'slug', 'is_active'];

    public function cities()
    {
        return $this->hasMany(City::class);
    }
}
