<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CommissionAgreement;
use App\Models\CommissionRecord;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorStatusLog;
use Illuminate\Http\Request;

/**
 * Admin / PR back-office (Deliverable 3 §10). Guard with role middleware
 * (admin, pr_agent); finance/role actions are admin-only. Payload shapes match
 * the frontend admin dashboard data layer.
 */
class AdminController extends Controller
{
    public function dashboard()
    {
        $gmv = Booking::whereIn('status', ['confirmed', 'deposit_paid', 'completed'])->sum('total_amount');
        $accrued = CommissionRecord::where('is_billable', true)->sum('commission_amount');

        return response()->json(['data' => [
            'kpis' => [
                ['label' => 'GMV (quarter)', 'value' => 'EGP '.number_format($gmv / 1_000_000, 1).'M', 'delta' => '+18%'],
                ['label' => 'Active vendors', 'value' => (string) Vendor::where('status', 'active')->count(), 'delta' => '+9'],
                ['label' => 'Pending onboarding', 'value' => (string) Vendor::where('status', 'pending')->count()],
                ['label' => 'Inquiries (30d)', 'value' => '612', 'delta' => '+22%'],
                ['label' => 'Conversion', 'value' => '19%'],
                ['label' => 'Commission accrued', 'value' => 'EGP '.number_format($accrued / 1000).'k'],
            ],
            'byCategory' => VendorCategory::withCount('vendors')->get()
                ->map(fn ($c) => ['cat' => $c->name_en, 'count' => $c->vendors_count]),
            'onboarding' => Vendor::whereIn('status', ['pending'])->with('category', 'area')->latest()->take(10)->get()
                ->map(fn ($v) => [
                    'id' => $v->id,
                    'name' => $v->business_name,
                    'category' => $v->category->name_en ?? '',
                    'area' => $v->area->name_en ?? '',
                    'submitted' => $v->created_at->toDateString(),
                    'status' => $v->status,
                ]),
            'commission' => CommissionAgreement::with('vendor:id,business_name')->get()
                ->map(fn ($a) => [
                    'vendor' => $a->vendor->business_name ?? '',
                    'roi' => (bool) $a->roi_reached,
                    'cumulative' => (float) $a->cumulative_revenue,
                    'threshold' => (float) $a->roi_threshold,
                    'accrued' => (float) CommissionRecord::where('vendor_id', $a->vendor_id)->where('is_billable', true)->sum('commission_amount'),
                ]),
        ]]);
    }

    public function approveVendor(Request $request, Vendor $vendor)
    {
        abort_unless($vendor->area?->city?->slug === config('marketplace.launch_city_slug'), 422, 'The launch market is Mansoura only.');
        $data = $request->validate([
            'commission_rate' => ['sometimes', 'numeric', 'between:0,100'],
            'roi_threshold' => ['required', 'numeric', 'min:0'],
            'roi_basis' => ['sometimes', 'in:attributed_revenue,marketing_spend_recovered'],
            'verification_status' => ['sometimes', 'in:unverified,verified'],
        ]);

        $from = $vendor->status;
        $vendor->update([
            'status' => 'active',
            'verification_status' => $data['verification_status'] ?? 'verified',
            'published_at' => now(),
        ]);
        $vendor->commissionAgreement()->updateOrCreate([], [
            'commission_rate' => $data['commission_rate'] ?? 10.00,
            'roi_threshold' => 0,
            'roi_basis' => $data['roi_basis'] ?? 'attributed_revenue',
            'roi_reached' => true,
            'roi_reached_at' => now(),
            'billing_active' => true,
            'effective_from' => now(),
        ]);
        VendorStatusLog::create(['vendor_id' => $vendor->id, 'changed_by' => $request->user()->id, 'from_status' => $from, 'to_status' => 'active', 'reason' => 'Approved']);

        return response()->json(['data' => $vendor->fresh('commissionAgreement')]);
    }

    public function rejectVendor(Request $request, Vendor $vendor)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $from = $vendor->status;
        $vendor->update(['status' => 'rejected']);
        VendorStatusLog::create(['vendor_id' => $vendor->id, 'changed_by' => $request->user()->id, 'from_status' => $from, 'to_status' => 'rejected', 'reason' => $data['reason']]);

        return response()->json(['data' => $vendor]);
    }

    /** GET /admin/vendors — searchable list for the management table. */
    public function vendors(Request $request)
    {
        $rows = Vendor::with('category:id,name_en', 'area:id,name_en')
            ->when($request->query('q'), fn ($query, $q) => $query->where('business_name', 'like', "%{$q}%"))
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'name' => $v->business_name,
                'category' => $v->category->name_en ?? '',
                'area' => $v->area->name_en ?? '',
                'rating' => (float) $v->avg_rating,
                'status' => $v->status,
                'featured' => (bool) $v->is_featured,
            ]);

        return response()->json(['data' => $rows]);
    }

    /** PATCH /admin/vendors/{vendor}/feature — toggle the featured flag. */
    public function toggleFeature(Vendor $vendor)
    {
        $vendor->update(['is_featured' => ! $vendor->is_featured]);

        return response()->json(['data' => ['id' => $vendor->id, 'featured' => (bool) $vendor->is_featured]]);
    }

    /** PATCH /admin/vendors/{vendor}/suspend — toggle suspend/active. */
    public function toggleSuspend(Request $request, Vendor $vendor)
    {
        $from = $vendor->status;
        $to = $vendor->status === 'suspended' ? 'active' : 'suspended';
        $vendor->update(['status' => $to]);
        VendorStatusLog::create([
            'vendor_id' => $vendor->id, 'changed_by' => $request->user()->id,
            'from_status' => $from, 'to_status' => $to, 'reason' => 'Admin toggle',
        ]);

        return response()->json(['data' => ['id' => $vendor->id, 'status' => $to]]);
    }
}
