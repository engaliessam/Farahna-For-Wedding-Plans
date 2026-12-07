<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['user_id', 'category_id', 'area_id', 'business_name', 'slug', 'tagline', 'description', 'logo_url', 'cover_image_url', 'address_line', 'latitude', 'longitude', 'phone', 'whatsapp', 'email', 'website', 'instagram', 'established_year', 'experience_years', 'status', 'verification_status', 'is_featured', 'is_sample', 'min_price', 'max_price', 'currency', 'avg_rating', 'reviews_count', 'profile_completeness', 'published_at', 'source', 'external_id', 'scraped_at', 'claimed_at'];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_sample' => 'boolean',
            'min_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'avg_rating' => 'decimal:2',
            'published_at' => 'datetime',
            'scraped_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function category()
    {
        return $this->belongsTo(VendorCategory::class, 'category_id');
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    public function venue()
    {
        return $this->hasOne(Venue::class);
    }

    public function services()
    {
        return $this->hasMany(Service::class);
    }

    public function packages()
    {
        return $this->hasMany(Package::class);
    }

    public function availabilitySlots()
    {
        return $this->hasMany(AvailabilitySlot::class);
    }

    public function appointments()
    {
        return $this->hasMany(VendorAppointment::class);
    }

    public function inquiries()
    {
        return $this->hasMany(Inquiry::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function commissionAgreement()
    {
        return $this->hasOne(CommissionAgreement::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(VendorSubscription::class);
    }

    public function subscriptionOrders()
    {
        return $this->hasMany(SubscriptionOrder::class);
    }

    public function activeSubscription()
    {
        return $this->hasOne(VendorSubscription::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereIn('status', ['active', 'trialing'])
            ->where(fn ($dates) => $dates->whereNull('ends_at')->orWhere('ends_at', '>', now()))
        );
    }

    public function promotedListings()
    {
        return $this->hasMany(PromotedListing::class);
    }

    public function promotionOrders()
    {
        return $this->hasMany(PromotionOrder::class);
    }

    public function media()
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function approvedMedia()
    {
        return $this->morphMany(Media::class, 'mediable')
            ->where('moderation_status', 'approved');
    }

    public function approvedCoverMedia()
    {
        return $this->morphOne(Media::class, 'mediable')->ofMany(
            ['sort_order' => 'min', 'id' => 'min'],
            fn (Builder $query) => $query
                ->where('moderation_status', 'approved')
                ->where('is_cover', true),
        );
    }

    public function approvedFallbackMedia()
    {
        return $this->morphOne(Media::class, 'mediable')->ofMany(
            ['sort_order' => 'min', 'id' => 'min'],
            fn (Builder $query) => $query->where('moderation_status', 'approved'),
        );
    }

    public function statusLogs()
    {
        return $this->hasMany(VendorStatusLog::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('status', 'active')
            ->whereNotNull('published_at')
            ->when(config('marketplace.hide_sample_vendors'), fn (Builder $q) => $q->where('is_sample', false))
            ->whereHas('area', fn (Builder $area) => $area
                ->where('is_active', true)
                ->whereHas('city', fn (Builder $city) => $city
                    ->where('is_active', true)
                    ->where('slug', config('marketplace.launch_city_slug'))
                    ->whereHas('governorate', fn (Builder $governorate) => $governorate->where('is_active', true))
                )
            );
    }
}
