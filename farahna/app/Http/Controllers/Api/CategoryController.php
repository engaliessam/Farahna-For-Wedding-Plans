<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VendorCategory;

class CategoryController extends Controller
{
    /** GET /categories — the four categories with active-vendor counts. */
    public function index()
    {
        $categories = VendorCategory::withCount(['vendors' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($c) => [
                'slug' => $c->slug,
                'label' => $c->name_en,
                'name' => $c->name_en,
                'name_ar' => $c->name_ar,
                'count' => $c->vendors_count, // the home card reads `count`
                'vendors_count' => $c->vendors_count,
            ]);

        return response()->json(['data' => $categories]);
    }
}
