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
        $vendorIds = Favorite::where('user_id', $request->user()->id)->pluck('vendor_id');

        $vendors = Vendor::whereIn('id', $vendorIds)
            ->when($request->query('category'), fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
            ->with(['category', 'area'])->paginate(20);

        return VendorResource::collection($vendors);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['vendor_id' => ['required', 'integer', 'exists:vendors,id']]);

        $fav = Favorite::firstOrCreate(['user_id' => $request->user()->id, 'vendor_id' => $data['vendor_id']]);

        return response()->json(['data' => $fav], $fav->wasRecentlyCreated ? 201 : 409);
    }

    public function destroy(Request $request, int $vendorId)
    {
        Favorite::where('user_id', $request->user()->id)->where('vendor_id', $vendorId)->delete();

        return response()->noContent();
    }
}
