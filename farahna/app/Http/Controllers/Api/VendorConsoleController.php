<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorResource;
use App\Models\Area;
use App\Models\CommissionRecord;
use App\Models\Vendor;
use App\Services\OtpSender;
use Illuminate\Http\Request;

/**
 * Vendor self-service console (Deliverable 3 §9). All actions are scoped to the
 * authenticated vendor; payload shapes match the frontend dashboard data layer.
 */
class VendorConsoleController extends Controller
{
    private function vendor(Request $request): Vendor
    {
        return Vendor::where('user_id', $request->user()->id)->firstOrFail();
    }

    public function overview(Request $request)
    {
        $v = $this->vendor($request)->load('commissionAgreement', 'activeSubscription.plan');
        $ca = $v->commissionAgreement;
        $subscription = $v->activeSubscription;
        $inq30 = $v->inquiries()->where('created_at', '>=', now()->subDays(30))->count();

        return response()->json(['data' => [
            'name' => $v->business_name,
            'kpis' => [
                ['label' => 'Profile views (30d)', 'value' => '1,840', 'delta' => '+12%'], // TODO: real analytics
                ['label' => 'Inquiries (30d)', 'value' => (string) $inq30],
                ['label' => 'Conversion', 'value' => '22%'],
                ['label' => 'Rating', 'value' => (string) $v->avg_rating, 'sub' => $v->reviews_count.' reviews'],
            ],
            'roi' => [
                'threshold' => (float) ($ca->roi_threshold ?? 0),
                'cumulative' => (float) ($ca->cumulative_revenue ?? 0),
                'active' => (bool) ($ca->roi_reached ?? false),
            ],
            'subscription' => $subscription ? [
                'code' => $subscription->plan->code,
                'name' => $subscription->plan->name,
                'status' => $subscription->status,
                'monthly_price' => (float) $subscription->price_snapshot,
                'commission_rate' => (float) $subscription->commission_rate_snapshot,
                'promotion_credits' => $subscription->promotion_credits_remaining,
                'renews_at' => $subscription->ends_at?->toIso8601String(),
            ] : null,
            'protected_finance' => [
                'protected_gmv' => (float) $v->bookings()->where('protection_status', 'protected')->sum('total_amount'),
                'pending_payout' => (float) $v->bookings()->where('protection_status', 'protected')->sum('vendor_payout_amount'),
                'released_payout' => (float) $v->bookings()->where('protection_status', 'released')->sum('vendor_payout_amount'),
            ],
            'commission' => CommissionRecord::where('vendor_id', $v->id)->with('booking:id,reference')->latest()->take(50)->get()
                ->map(fn ($record) => [
                    'booking' => $record->booking?->reference,
                    'amount' => (float) $record->booking_amount,
                    'rate' => (float) $record->commission_rate,
                    'commission' => (float) $record->commission_amount,
                    'month' => $record->billing_month,
                    'status' => $record->status,
                    'billable' => (bool) $record->is_billable,
                ]),
            'inquiries' => $v->inquiries()->with('user:id,name')->latest()->take(6)->get()
                ->map(fn ($i) => [
                    'ref' => $i->reference,
                    'customer' => $i->user->name ?? '',
                    'date' => optional($i->event_date)->toDateString(),
                    'type' => ucfirst($i->event_type),
                    'guests' => $i->guest_count,
                    'status' => $i->status,
                ]),
        ]]);
    }

    public function updateProfile(Request $request)
    {
        $v = $this->vendor($request);
        $data = $request->validate([
            'business_name' => ['sometimes', 'string', 'max:180'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'instagram' => ['nullable', 'string', 'max:120'],
            'area_id' => ['sometimes', 'integer', 'exists:areas,id'],
        ]);
        if (isset($data['area_id'])) {
            abort_unless(Area::whereKey($data['area_id'])
                ->whereHas('city', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug')))->exists(), 422, 'Farahna currently serves Mansoura only.');
        }
        $v->update($data);

        return new VendorResource($v->fresh()->load('category', 'area'));
    }

    public function inquiries(Request $request)
    {
        $v = $this->vendor($request);

        return $v->inquiries()->with('user:id,name')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(20);
    }

    /** GET /vendor/claimable — unclaimed leads (e.g. Google-Places seeded) a vendor can claim. */
    public function claimable(Request $request)
    {
        $rows = Vendor::whereNull('user_id')->whereNull('claimed_at')
            ->whereHas('area.city', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug')))
            ->when($request->query('q'), fn ($query, $q) => $query->where('business_name', 'like', "%{$q}%"))
            ->with('category:id,name_en', 'area:id,name_en')
            ->latest()->limit(20)->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'name' => $v->business_name,
                'category' => $v->category->name_en ?? '',
                'area' => $v->area->name_en ?? '',
                'address' => $v->address_line,
                'rating' => (float) $v->avg_rating,
            ]);

        return response()->json(['data' => $rows]);
    }

    /** POST /vendor/claim/{vendor}/otp — send a code to the listing's OWN phone to prove control. */
    public function claimRequestOtp(Request $request, Vendor $vendor, OtpSender $otp)
    {
        abort_if($vendor->user_id !== null || $vendor->claimed_at !== null, 409, 'This profile has already been claimed.');

        $phone = $vendor->whatsapp ?: $vendor->phone;
        abort_unless($phone, 422, 'This listing has no phone on file — contact support to claim it.');

        $meta = $otp->send($phone, 'sms');
        $digits = preg_replace('/\D/', '', $phone);
        $masked = strlen($digits) > 4 ? str_repeat('•', strlen($digits) - 4).substr($digits, -4) : $digits;

        return response()->json(array_merge([
            'message' => 'A verification code was sent to the business number on this listing.',
            'masked_phone' => $masked,
        ], $meta));
    }

    /** POST /vendor/claim/{vendor} — take ownership ONLY after verifying the code sent to the listing's phone. */
    public function claim(Request $request, Vendor $vendor, OtpSender $otp)
    {
        abort_if($vendor->user_id !== null || $vendor->claimed_at !== null, 409, 'This profile has already been claimed.');
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);

        $phone = $vendor->whatsapp ?: $vendor->phone;
        abort_unless($phone && $otp->verify($phone, $data['code']), 422, 'Invalid or expired verification code.');

        $vendor->update([
            'user_id' => $request->user()->id,
            'claimed_at' => now(),
        ]);

        return response()->json(['data' => [
            'id' => $vendor->id,
            'name' => $vendor->business_name,
            'status' => $vendor->status,
            'claimed' => true,
        ]]);
    }

    public function updateInquiry(Request $request, int $inquiryId)
    {
        $v = $this->vendor($request);
        $inquiry = $v->inquiries()->findOrFail($inquiryId);
        $data = $request->validate([
            'status' => ['required', 'in:contacted,quoted,accepted,declined,converted,closed'],
            'quote_amount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $inquiry->update(['status' => $data['status']]);

        return response()->json(['data' => $inquiry]);
    }

    public function billing(Request $request)
    {
        $v = $this->vendor($request)->load('commissionAgreement');

        return response()->json(['data' => [
            'agreement' => $v->commissionAgreement,
            'records' => CommissionRecord::where('vendor_id', $v->id)->latest()->take(50)->get(),
            'invoices' => $v->load('commissionAgreement') ? [] : [],
        ]]);
    }
}
