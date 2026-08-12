<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PromotedListing;
use App\Models\SubscriptionPlan;
use App\Models\Vendor;
use App\Models\VendorSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MarketplaceController extends Controller
{
    public function plans()
    {
        return response()->json(['data' => SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function subscription(Request $request)
    {
        $vendor = $this->vendor($request);

        return response()->json(['data' => $vendor->activeSubscription()->with('plan')->first()]);
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate(['plan_code' => ['required', 'string', 'exists:subscription_plans,code']]);
        $vendor = $this->vendor($request);
        $plan = SubscriptionPlan::where('code', $data['plan_code'])->where('is_active', true)->firstOrFail();

        $subscription = DB::transaction(function () use ($vendor, $plan) {
            VendorSubscription::where('vendor_id', $vendor->id)->whereIn('status', ['active', 'trialing'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false]);

            $trial = (float) $plan->monthly_price > 0;
            $subscription = VendorSubscription::create([
                'vendor_id' => $vendor->id,
                'subscription_plan_id' => $plan->id,
                'status' => $trial ? 'trialing' : 'active',
                'starts_at' => now(),
                'ends_at' => $trial ? now()->addDays(14) : null,
                'auto_renew' => ! $trial,
                'provider' => $trial ? 'trial' : 'free',
                'promotion_credits_remaining' => $plan->promotion_credits,
                'price_snapshot' => $plan->monthly_price,
                'commission_rate_snapshot' => $plan->commission_rate,
            ]);

            $vendor->commissionAgreement()->updateOrCreate([], [
                'commission_rate' => $plan->commission_rate,
                'roi_threshold' => 0,
                'roi_basis' => 'attributed_revenue',
                'roi_reached' => true,
                'roi_reached_at' => now(),
                'billing_active' => true,
                'effective_from' => now(),
            ]);

            return $subscription;
        });

        return response()->json(['data' => $subscription->load('plan')], 201);
    }

    public function promotions(Request $request)
    {
        return $this->vendor($request)->promotedListings()->latest()->paginate(20);
    }

    public function promote(Request $request)
    {
        $data = $request->validate([
            'placement' => ['required', 'in:search,category,homepage'],
            'starts_at' => ['required', 'date', 'after_or_equal:today'],
            'days' => ['required', 'integer', 'min:1', 'max:30'],
        ]);
        $vendor = $this->vendor($request);
        $promotion = DB::transaction(function () use ($vendor, $data) {
            $subscription = $vendor->activeSubscription()->lockForUpdate()->first();
            $usesCredit = $subscription && $subscription->promotion_credits_remaining > 0;
            if ($usesCredit) {
                $subscription->decrement('promotion_credits_remaining');
            }
            $startsAt = Carbon::parse($data['starts_at'])->startOfDay();

            return PromotedListing::create([
                'vendor_id' => $vendor->id,
                'vendor_subscription_id' => $subscription?->id,
                'placement' => $data['placement'],
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addDays($data['days']),
                'total_price' => $usesCredit ? 0 : config('marketplace.promotion_daily_price') * $data['days'],
                'used_plan_credit' => $usesCredit,
                'status' => 'pending',
            ]);
        });

        return response()->json(['data' => $promotion], 201);
    }

    public function approvePromotion(Request $request, PromotedListing $promotedListing)
    {
        abort_unless($promotedListing->status === 'pending', 409, 'Only pending promotions can be approved.');
        $promotedListing->update(['status' => 'active', 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return response()->json(['data' => $promotedListing]);
    }

    private function vendor(Request $request): Vendor
    {
        return Vendor::where('user_id', $request->user()->id)
            ->whereHas('area.city', fn ($query) => $query->where('slug', config('marketplace.launch_city_slug')))
            ->firstOrFail();
    }
}
