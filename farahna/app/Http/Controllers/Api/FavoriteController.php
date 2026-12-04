<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorResource;
use App\Models\Favorite;
use App\Models\Vendor;
use Illuminate\Http\Request;

/** Wishlist (Deliverable 3 §5). */
class FavoriteController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'category' => ['sometimes', 'string', 'exists:vendor_categories,slug'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $vendorIds = Favorite::where('user_id', $request->user()->id)->pluck('vendor_id');

        $vendors = Vendor::query()->publiclyVisible()->whereIn('id', $vendorIds)
            ->when($filters['category'] ?? null, fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
            ->with([
                'category',
                'area.city.governorate',
                'media' => fn ($media) => $media->where('moderation_status', 'approved')
                    ->where('is_cover', true)->orderBy('sort_order'),
            ])->latest()->paginate($filters['per_page'] ?? 20);

        return VendorResource::collection($vendors);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['vendor_id' => ['required', 'integer']]);
        Vendor::query()->publiclyVisible()->findOrFail($data['vendor_id']);

        $fav = Favorite::firstOrCreate(['user_id' => $request->user()->id, 'vendor_id' => $data['vendor_id']]);

        return response()->json(['data' => [
            'vendor_id' => (int) $fav->vendor_id,
            'saved' => true,
        ]], $fav->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $vendor)
    {
        Favorite::where('user_id', $request->user()->id)->where('vendor_id', $vendor)->delete();

        return response()->noContent();
    }
}
