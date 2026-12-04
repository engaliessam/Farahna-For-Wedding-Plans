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
            ->whereHas('cities', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug'))->where('is_active', true))
            ->orderBy('name_en')->get(['id', 'name_en', 'name_ar'])]);
    }

    public function cities(Request $request)
    {
        $request->validate(['governorate_id' => ['required', 'integer', 'exists:governorates,id']]);

        return response()->json(['data' => City::where('governorate_id', $request->governorate_id)
            ->where('slug', config('marketplace.launch_city_slug'))
            ->where('is_active', true)
            ->whereHas('governorate', fn ($governorate) => $governorate->where('is_active', true))
            ->orderBy('name_en')->get(['id', 'name_en', 'name_ar'])]);
    }

    public function areas(Request $request)
    {
        $request->validate([
            // Optional: without it the launch city's districts are returned.
            'city_id' => ['sometimes', 'integer', 'exists:cities,id'],
            'q' => ['sometimes', 'string', 'max:80'],
        ]);

        $areas = Area::query()
            ->when($request->filled('city_id'), fn ($query) => $query->where('city_id', $request->integer('city_id')))
            ->whereHas('city', fn ($city) => $city
                ->where('slug', config('marketplace.launch_city_slug'))
                ->where('is_active', true)
                ->whereHas('governorate', fn ($governorate) => $governorate->where('is_active', true)))
            ->where('is_active', true)
            ->when($request->filled('q'), fn ($query) => $query->where(function ($where) use ($request) {
                $term = mb_strtolower(trim($request->string('q')->toString()), 'UTF-8');
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
                $pattern = '%'.$escaped.'%';
                $where->whereRaw("LOWER(name_en) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(name_ar) LIKE ? ESCAPE '!'", [$pattern]);
            }))
            ->orderBy('name_en')->limit(50)
            ->get(['id', 'name_en', 'name_ar', 'latitude', 'longitude'])
            ->map(fn ($area) => [
                'id' => $area->id,
                'name_en' => $area->name_en,
                'name_ar' => $area->name_ar,
                'lat' => $area->latitude !== null ? (float) $area->latitude : null,
                'lng' => $area->longitude !== null ? (float) $area->longitude : null,
            ]);

        return response()->json(['data' => $areas]);
    }
}
