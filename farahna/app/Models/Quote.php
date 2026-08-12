<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    protected $fillable = ['inquiry_id', 'vendor_id', 'customer_id', 'status', 'latest_version'];

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function versions()
    {
        return $this->hasMany(QuoteVersion::class);
    }

    public function latestVersion()
    {
        return $this->hasOne(QuoteVersion::class)->ofMany('version', 'max');
    }
}
