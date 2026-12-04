<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PackageResource;
use App\Http\Resources\ServiceResource;
use App\Models\Package;
use App\Models\Service;
use App\Models\Vendor;
use Illuminate\Http\Request;

class VendorCatalogController extends Controller
{
    public function packages(Request $request)
    {
        return PackageResource::collection($this->vendor($request)->packages()
            ->orderBy('sort_order')->orderBy('id')->paginate(50));
    }

    public function storePackage(Request $request)
    {
        $package = $this->vendor($request)->packages()->create($this->packageData($request));

        return (new PackageResource($package))->response()->setStatusCode(201);
    }

    public function updatePackage(Request $request, Package $package)
    {
        $this->owns($request, $package->vendor_id);
        $package->update($this->packageData($request, true));

        return new PackageResource($package->fresh());
    }

    public function archivePackage(Request $request, Package $package)
    {
        $this->owns($request, $package->vendor_id);
        $package->update(['is_active' => false]);

        return response()->noContent();
    }

    public function services(Request $request)
    {
        return ServiceResource::collection($this->vendor($request)->services()
            ->orderBy('sort_order')->orderBy('id')->paginate(50));
    }

    public function storeService(Request $request)
    {
        $service = $this->vendor($request)->services()->create($this->serviceData($request));

        return (new ServiceResource($service))->response()->setStatusCode(201);
    }

    public function updateService(Request $request, Service $service)
    {
        $this->owns($request, $service->vendor_id);
        $service->update($this->serviceData($request, true));

        return new ServiceResource($service->fresh());
    }

    public function archiveService(Request $request, Service $service)
    {
        $this->owns($request, $service->vendor_id);
        $service->update(['is_active' => false]);

        return response()->noContent();
    }

    private function packageData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:150'],
            'tier_level' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'description' => ['nullable', 'string', 'max:3000'],
            'price' => [$partial ? 'sometimes' : 'required', 'numeric', 'min:0', 'max:9999999999.99'],
            'price_type' => ['sometimes', 'in:fixed,per_person,per_hour,starting_at'],
            'currency' => ['sometimes', 'in:EGP'],
            'capacity_included' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'duration_hours' => ['nullable', 'numeric', 'min:0.5', 'max:99.9'],
            'time_slot' => ['sometimes', 'in:daytime,evening,full_day,any'],
            'day_type' => ['sometimes', 'in:weekday,weekend,any'],
            'inclusions' => ['nullable', 'array', 'max:30'],
            'inclusions.*' => ['string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:-32768,32767'],
        ]);
    }

    private function serviceData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'base_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'price_type' => ['sometimes', 'in:fixed,per_person,per_hour,per_session,starting_at,rent,buy'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_addon' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:-32768,32767'],
        ]);
    }

    private function vendor(Request $request): Vendor
    {
        return Vendor::query()->where('user_id', $request->user()->id)->where('status', 'active')->firstOrFail();
    }

    private function owns(Request $request, int $vendorId): void
    {
        abort_unless($this->vendor($request)->id === $vendorId, 404);
    }
}
