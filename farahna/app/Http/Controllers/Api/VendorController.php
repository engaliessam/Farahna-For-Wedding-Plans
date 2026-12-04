<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorResource;
use App\Models\AvailabilitySlot;
use App\Models\Vendor;
use App\Services\VendorCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VendorController extends Controller
{
    /**
     * Unified, location-aware discovery across all categories.
     * Mirrors Deliverable 3 §4.1 (filters, sort, pagination).
     */
    public function index(Request $request, VendorCalendar $calendar)
    {
        $validated = $request->validate([
            'category' => ['sometimes', 'string', Rule::exists('vendor_categories', 'slug')],
            'area_id' => 'sometimes|integer|exists:areas,id',
            'governorate_id' => 'sometimes|integer|exists:governorates,id',
            'lat' => 'sometimes|required_with:lng|numeric|between:-90,90',
            'lng' => 'sometimes|required_with:lat|numeric|between:-180,180',
            'radius_km' => 'sometimes|numeric|min:1|max:200',
            'q' => 'sometimes|string|max:120',
            'price_min' => 'sometimes|numeric|min:0',
            'price_max' => 'sometimes|numeric|min:0',
            'rating_min' => 'sometimes|numeric|between:0,5',
            'verified' => 'sometimes|boolean',
            'featured' => 'sometimes|boolean',
            'available_on' => 'sometimes|date',
            'guests' => 'sometimes|integer|min:1|max:5000',
            'sort' => 'sometimes|in:recommended,distance,rating,price,newest,-rating,-price',
            'per_page' => 'sometimes|integer|min:1|max:50',
        ]);

        // Route-default category (e.g. /venues) wins if present.
        $category = $request->route('category') ?? ($validated['category'] ?? null);

        if (($validated['sort'] ?? null) === 'distance' && ! isset($validated['lat'], $validated['lng'])) {
            throw ValidationException::withMessages([
                'sort' => ['Latitude and longitude are required when sorting by distance.'],
            ]);
        }

        $query = Vendor::query()
            ->publiclyVisible()
            ->withExists(['promotedListings as is_sponsored' => fn ($promotion) => $promotion
                ->live()
                ->where('placement', $category ? 'category' : 'search')])
            ->with([
                'category',
                'area.city.governorate',
                'approvedCoverMedia',
                'approvedFallbackMedia',
                'venue',
            ]);

        $query->when($category, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $category)));
        $query->when($validated['area_id'] ?? null, fn ($q, $v) => $q->where('area_id', $v));
        $query->when($validated['governorate_id'] ?? null, fn ($q, $v) => $q->whereHas('area.city', fn ($c) => $c->where('governorate_id', $v)));
        $query->when($validated['price_min'] ?? null, fn ($q, $v) => $q->where('max_price', '>=', $v));
        $query->when($validated['price_max'] ?? null, fn ($q, $v) => $q->where('min_price', '<=', $v));
        $query->when($validated['rating_min'] ?? null, fn ($q, $v) => $q->where('avg_rating', '>=', $v));
        $query->when($request->boolean('verified'), fn ($q) => $q->where('verification_status', 'verified'));
        $query->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true));
        // Halls that can seat the couple's guest count.
        $query->when($validated['guests'] ?? null, fn ($q, $v) => $q->whereHas('venue', fn ($venue) => $venue->where('seated_capacity', '>=', $v)));
        $search = trim((string) ($validated['q'] ?? ''));
        if ($search !== '') {
            // LOWER + a bound LIKE pattern works consistently on SQLite, MySQL,
            // and PostgreSQL. Escape wildcard characters so the user's query is
            // treated as text rather than as part of the SQL pattern language.
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Str::lower($search));
            $pattern = '%'.$escaped.'%';
            $query->where(function ($searchQuery) use ($pattern) {
                $searchQuery
                    ->whereRaw("LOWER(COALESCE(business_name, '')) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('area', function ($area) use ($pattern) {
                        $area->where(function ($location) use ($pattern) {
                            $location
                                ->whereRaw("LOWER(COALESCE(areas.name_en, '')) LIKE ? ESCAPE '!'", [$pattern])
                                ->orWhereRaw("LOWER(COALESCE(areas.name_ar, '')) LIKE ? ESCAPE '!'", [$pattern])
                                ->orWhereHas('city', function ($city) use ($pattern) {
                                    $city->where(function ($cityName) use ($pattern) {
                                        $cityName
                                            ->whereRaw("LOWER(COALESCE(cities.name_en, '')) LIKE ? ESCAPE '!'", [$pattern])
                                            ->orWhereRaw("LOWER(COALESCE(cities.name_ar, '')) LIKE ? ESCAPE '!'", [$pattern]);
                                    });
                                });
                        });
                    });
            });
        }

        // Discovery uses the same authoritative conflict rules as the public
        // calendar instead of treating any raw `available` row as bookable.
        if ($date = $validated['available_on'] ?? null) {
            $slots = AvailabilitySlot::query()
                ->whereDate('date', $date)
                ->where('status', 'available')
                ->get();
            $bookableVendorIds = $calendar->publiclyBookableSlots($slots)
                ->pluck('vendor_id')->unique()->values();
            $query->whereIn('vendors.id', $bookableVendorIds);
        }

        // City-scale equirectangular distance expressed with portable arithmetic.
        // SQLite installations do not necessarily include trigonometric SQL
        // functions, so calculate the longitude scale in PHP and compare squared
        // metres in SQL. The public API caps this search at 200 km.
        if (isset($validated['lat'], $validated['lng'])) {
            $latitude = (float) $validated['lat'];
            $longitude = (float) $validated['lng'];
            $radiusMetres = (float) ($validated['radius_km'] ?? 25) * 1000;
            $metresPerLatitudeDegree = 111_195.0;
            $metresPerLongitudeDegree = $metresPerLatitudeDegree * abs(cos(deg2rad($latitude)));
            $longitudeDelta = '(CASE WHEN ABS(longitude - ?) > 180 '
                .'THEN 360 - ABS(longitude - ?) ELSE ABS(longitude - ?) END)';
            $distanceSquared = '(((latitude - ?) * ?) * ((latitude - ?) * ?)) + '
                ."(({$longitudeDelta} * ?) * ({$longitudeDelta} * ?))";
            $distanceBindings = [
                $latitude, $metresPerLatitudeDegree, $latitude, $metresPerLatitudeDegree,
                $longitude, $longitude, $longitude, $metresPerLongitudeDegree,
                $longitude, $longitude, $longitude, $metresPerLongitudeDegree,
            ];

            $query->whereNotNull('latitude')->whereNotNull('longitude')
                ->selectRaw("vendors.*, {$distanceSquared} AS distance_m_squared", $distanceBindings)
                // Multiplication gives SQLite's bound value numeric affinity;
                // MySQL and PostgreSQL infer the same numeric comparison.
                ->whereRaw("{$distanceSquared} <= (? * 1.0)", [...$distanceBindings, $radiusMetres ** 2]);
        }

        match ($validated['sort'] ?? 'recommended') {
            'distance' => $query->orderBy('distance_m_squared'),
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
        $vendor = Vendor::query()->publiclyVisible()->whereKey($vendor->id)->firstOrFail();

        $vendor->load([
            'category',
            'area.city.governorate',
            'media' => fn ($media) => $media->where('moderation_status', 'approved')->orderBy('sort_order'),
            'packages' => fn ($packages) => $packages->where('is_active', true)->orderBy('sort_order'),
            'services' => fn ($services) => $services->where('is_active', true)->orderBy('sort_order'),
            'reviews' => fn ($reviews) => $reviews
                ->where('is_published', true)
                ->where('is_verified', true)
                ->with('user:id,name')
                ->latest()
                ->limit(20),
            'venue.fnbPackages' => fn ($packages) => $packages->where('is_active', true),
            'venue.amenities',
        ]);
        $vendor->loadExists(['promotedListings as is_sponsored' => fn ($promotion) => $promotion->live()]);

        return new VendorResource($vendor);
    }
}
