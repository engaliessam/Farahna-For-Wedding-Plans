<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\City;
use App\Models\Governorate;
use Illuminate\Http\Request;

/** Cascading geography lookups for filters & autocomplete (Deliverable 3 §3). */
class GeoController extends Controller
{
    public function governorates()
    {
        return response()->json(['data' => Governorate::where('is_active', true)
            ->whereHas('cities', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug')))
            ->get(['id', 'name_en', 'name_ar'])]);
    }

    public function cities(Request $request)
    {
        $request->validate(['governorate_id' => ['required', 'integer', 'exists:governorates,id']]);

        return response()->json(['data' => City::where('governorate_id', $request->governorate_id)
            ->where('slug', config('marketplace.launch_city_slug'))
            ->where('is_active', true)->get(['id', 'name_en', 'name_ar'])]);
    }

    public function areas(Request $request)
    {
        $request->validate([
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'q' => ['sometimes', 'string', 'max:80'],
        ]);

        return response()->json(['data' => Area::where('city_id', $request->city_id)
            ->whereHas('city', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug')))
            ->where('is_active', true)
            ->when($request->q, fn ($query, $q) => $query->where(fn ($w) => $w->where('name_en', 'like', "%{$q}%")->orWhere('name_ar', 'like', "%{$q}%")))
            ->get(['id', 'name_en', 'name_ar', 'latitude as lat', 'longitude as lng'])]);
    }
}
