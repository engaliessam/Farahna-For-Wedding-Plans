<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorResource;
use App\Models\Vendor;
use Illuminate\Http\Request;

class VendorController extends Controller
{
    /**
     * Unified, location-aware discovery across all categories.
     * Mirrors Deliverable 3 §4.1 (filters, sort, pagination).
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'category' => 'sometimes|in:hall,makeup,photography,dress',
            'area_id' => 'sometimes|integer|exists:areas,id',
            'governorate_id' => 'sometimes|integer|exists:governorates,id',
            'lat' => 'sometimes|numeric|between:-90,90',
            'lng' => 'sometimes|numeric|between:-180,180',
            'radius_km' => 'sometimes|numeric|min:1|max:200',
            'q' => 'sometimes|string|max:120',
            'price_min' => 'sometimes|numeric|min:0',
            'price_max' => 'sometimes|numeric|min:0',
            'rating_min' => 'sometimes|numeric|between:0,5',
            'verified' => 'sometimes|boolean',
            'featured' => 'sometimes|boolean',
            'available_on' => 'sometimes|date',
            'sort' => 'sometimes|in:recommended,distance,rating,price,newest,-rating,-price',
            'per_page' => 'sometimes|integer|min:1|max:50',
        ]);

        // Route-default category (e.g. /venues) wins if present.
        $category = $request->route('category') ?? ($validated['category'] ?? null);

        $query = Vendor::query()
            ->where('status', 'active')
            ->whereNotNull('published_at')
            ->whereHas('area.city', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug')))
            ->withExists(['promotedListings as is_sponsored' => fn ($promotion) => $promotion->live()])
            ->with(['category', 'area', 'media' => fn ($m) => $m->where('is_cover', true)]);

        $query->when($category, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $category)));
        $query->when($validated['area_id'] ?? null, fn ($q, $v) => $q->where('area_id', $v));
        $query->when($validated['governorate_id'] ?? null, fn ($q, $v) => $q->whereHas('area.city', fn ($c) => $c->where('governorate_id', $v)));
        $query->when($validated['price_min'] ?? null, fn ($q, $v) => $q->where('max_price', '>=', $v));
        $query->when($validated['price_max'] ?? null, fn ($q, $v) => $q->where('min_price', '<=', $v));
        $query->when($validated['rating_min'] ?? null, fn ($q, $v) => $q->where('avg_rating', '>=', $v));
        $query->when($request->boolean('verified'), fn ($q) => $q->where('verification_status', 'verified'));
        $query->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true));
        $query->when($validated['q'] ?? null, fn ($q, $v) => $q->whereFullText(['business_name', 'description'], $v));

        // "Available on date" — only vendors with an open slot that day.
        $query->when($validated['available_on'] ?? null, fn ($q, $date) => $q->whereHas('availabilitySlots', fn ($s) => $s->whereDate('date', $date)->where('status', 'available')));

        // Proximity search via Haversine on the lat/lng columns (no POINT column dependency).
        if (isset($validated['lat'], $validated['lng'])) {
            $radius = ($validated['radius_km'] ?? 25) * 1000; // metres
            $hav = '(6371000 * acos(LEAST(1, cos(radians(?)) * cos(radians(latitude)) * '
                 .'cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))))';
            $query->whereNotNull('latitude')->whereNotNull('longitude')
                ->selectRaw("vendors.*, {$hav} AS distance_m", [$validated['lat'], $validated['lng'], $validated['lat']])
                ->havingRaw('distance_m <= ?', [$radius]);
        }

        match ($validated['sort'] ?? 'recommended') {
            'distance' => $query->orderByRaw('distance_m IS NULL, distance_m ASC'),
            'rating', '-rating' => $query->orderByDesc('avg_rating'),
            'price' => $query->orderBy('min_price'),
            '-price' => $query->orderByDesc('min_price'),
            'newest' => $query->orderByDesc('published_at'),
            default => $query->orderByDesc('is_sponsored')->orderByDesc('is_featured')->orderByDesc('avg_rating'),
        };

        return VendorResource::collection(
            $query->paginate($validated['per_page'] ?? 20)->withQueryString()
        );
    }

    /** Full vendor profile (hall detail or service-vendor detail). */
    public function show(Vendor $vendor)
    {
        abort_if($vendor->status !== 'active' || ! $vendor->published_at || $vendor->area?->city?->slug !== config('marketplace.launch_city_slug'), 404);

        $vendor->load([
            'category', 'area.city.governorate', 'media', 'packages', 'services',
            'reviews' => fn ($r) => $r->where('is_published', true)->latest()->limit(20),
            'venue.fnbPackages', 'venue.amenities',
        ]);

        return new VendorResource($vendor);
    }
}
