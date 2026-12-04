<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VendorCategory;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /** GET /categories — the four categories with active-vendor counts. */
    public function index(Request $request)
    {
        $language = str_starts_with(mb_strtolower((string) $request->header('Accept-Language')), 'ar') ? 'ar' : 'en';
        $categories = VendorCategory::withCount(['vendors' => fn ($query) => $query->publiclyVisible()])
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($c) => [
                'slug' => $c->slug,
                'label' => $language === 'ar' ? $c->name_ar : $c->name_en,
                'name' => $c->name_en,
                'name_ar' => $c->name_ar,
                'count' => $c->vendors_count, // the home card reads `count`
                'vendors_count' => $c->vendors_count,
            ]);

        return response()->json(['data' => $categories]);
    }
}
