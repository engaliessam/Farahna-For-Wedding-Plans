<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorCategory extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name_en', 'name_ar', 'icon', 'sort_order'];

    public function vendors()
    {
        return $this->hasMany(Vendor::class, 'category_id');
    }
}
