<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnerVendorResource;
use App\Http\Resources\VendorInquiryResource;
use App\Models\Area;
use App\Models\CommissionRecord;
use App\Models\Event;
use App\Models\FinancialLedgerTransaction;
use App\Models\Vendor;
use App\Services\IdentityNormalizer;
use App\Services\OtpSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Vendor self-service console (Deliverable 3 §9). All actions are scoped to the
 * authenticated vendor; payload shapes match the frontend dashboard data layer.
 */
class VendorConsoleController extends Controller
{
    private function vendor(Request $request): Vendor
    {
        return Vendor::where('user_id', $request->user()->id)->where('status', 'active')->firstOrFail();
    }

    public function overview(Request $request)
    {
        $v = $this->vendor($request)->load('commissionAgreement', 'activeSubscription.plan');
        $ca = $v->commissionAgreement;
        $subscription = $v->activeSubscription;
        $inq30 = $v->inquiries()->where('created_at', '>=', now()->subDays(30))->count();
        $converted30 = $v->inquiries()->where('created_at', '>=', now()->subDays(30))->where('status', 'converted')->count();
        $views30 = Event::where('vendor_id', $v->id)->where('name', 'vendor_view')->where('created_at', '>=', now()->subDays(30))->count();

        return response()->json(['data' => [
            'name' => $v->business_name,
            'slug' => $v->slug,
            'profile' => (new OwnerVendorResource($v->loadMissing('category', 'area')))->resolve($request),
            'kpis' => [
                ['label' => 'Profile views (30d)', 'value' => number_format($views30)],
                ['label' => 'Inquiries (30d)', 'value' => (string) $inq30],
                ['label' => 'Conversion', 'value' => $inq30 ? round($converted30 * 100 / $inq30, 1).'%' : '0%'],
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
                'released_payout' => (float) FinancialLedgerTransaction::whereHas('booking', fn ($booking) => $booking->where('vendor_id', $v->id))
                    ->where('type', 'payout')->sum('amount'),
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

    public function updateProfile(Request $request, IdentityNormalizer $normalizer)
    {
        $v = $this->vendor($request);
        $data = $request->validate([
            'business_name' => ['sometimes', 'string', 'max:180'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'instagram' => ['nullable', 'string', 'max:120'],
            'area_id' => ['sometimes', 'integer', 'exists:areas,id'],
        ]);
        foreach (['phone', 'whatsapp'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $normalizer->phone($data[$field]);
            }
        }
        if (isset($data['area_id'])) {
            abort_unless(Area::whereKey($data['area_id'])
                ->where('is_active', true)
                ->whereHas('city', fn ($city) => $city
                    ->where('slug', config('marketplace.launch_city_slug'))
                    ->where('is_active', true)
                    ->whereHas('governorate', fn ($governorate) => $governorate->where('is_active', true)))
                ->exists(), 422, 'Farahna currently serves the active Mansoura market only.');
        }
        $v->update($data);

        return new OwnerVendorResource($v->fresh()->load('category', 'area'));
    }

    public function inquiries(Request $request)
    {
        $v = $this->vendor($request);

        return VendorInquiryResource::collection($v->inquiries()->with(['user:id,name', 'package:id,name'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(20));
    }

    /** GET /vendor/claimable — unclaimed leads (e.g. Google-Places seeded) a vendor can claim. */
    public function claimable(Request $request)
    {
        $filters = $request->validate(['q' => ['sometimes', 'string', 'max:120']]);
        $rows = Vendor::whereNull('user_id')->whereNull('claimed_at')
            ->whereHas('area.city', fn ($city) => $city->where('slug', config('marketplace.launch_city_slug')))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where('business_name', 'like', "%{$q}%"))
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
        abort_if(Vendor::where('user_id', $request->user()->id)->exists(), 409, 'This account already owns a vendor profile.');

        $phone = $vendor->whatsapp ?: $vendor->phone;
        abort_unless($phone, 422, 'This listing has no phone on file — contact support to claim it.');

        $meta = $otp->sendVendorClaim($phone, 'sms');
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
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);

        $phone = $vendor->whatsapp ?: $vendor->phone;
        abort_unless($phone && $otp->verifyVendorClaim($phone, $data['code']), 422, 'Invalid or expired verification code.');
        $vendor = DB::transaction(function () use ($request, $vendor) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            abort_if($vendor->user_id !== null || $vendor->claimed_at !== null, 409, 'This profile has already been claimed.');
            abort_if(Vendor::where('user_id', $request->user()->id)->whereKeyNot($vendor->id)->exists(), 409, 'This account already owns a vendor profile.');
            $vendor->update(['user_id' => $request->user()->id, 'claimed_at' => now()]);

            return $vendor;
        }, 3);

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
            'status' => ['required', 'in:contacted,declined,closed'],
        ]);
        $allowed = match ($inquiry->status) {
            'new' => ['contacted', 'declined', 'closed'],
            'contacted', 'quoted' => ['declined', 'closed'],
            default => [],
        };
        abort_unless(in_array($data['status'], $allowed, true), 409, 'That inquiry transition is controlled by the quote and payment workflow.');
        $inquiry->update(['status' => $data['status']]);

        return new VendorInquiryResource($inquiry->fresh()->load(['user:id,name', 'package:id,name']));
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
