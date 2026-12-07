<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CommissionAgreement;
use App\Models\CommissionRecord;
use App\Models\Inquiry;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorStatusLog;
use App\Http\Resources\OwnerMediaResource;
use App\Models\Media;
use App\Models\ModerationAction;
use App\Services\ActivityNotifier;
use App\Services\AuditTrail;
use App\Services\TransactionalOutbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function dashboard()
    {
        $quarterStart = now()->startOfQuarter();
        $thirtyDaysAgo = now()->subDays(30);
        $gmv = Booking::whereIn('status', ['confirmed', 'deposit_paid', 'completed'])
            ->where('created_at', '>=', $quarterStart)->sum('total_amount');
        $accrued = CommissionRecord::where('is_billable', true)
            ->where('created_at', '>=', $quarterStart)->sum('commission_amount');
        $inquiries = Inquiry::where('created_at', '>=', $thirtyDaysAgo)->count();
        $converted = Inquiry::where('created_at', '>=', $thirtyDaysAgo)->where('status', 'converted')->count();
        $accruedByVendor = CommissionRecord::query()
            ->where('is_billable', true)
            ->selectRaw('vendor_id, COALESCE(SUM(commission_amount), 0) AS accrued')
            ->groupBy('vendor_id')->pluck('accrued', 'vendor_id');

        return response()->json(['data' => [
            'as_of' => now()->toIso8601String(),
            'period' => ['quarter_started_at' => $quarterStart->toDateString(), 'inquiry_days' => 30],
            'kpis' => [
                ['label' => 'GMV (quarter)', 'value' => 'EGP '.number_format($gmv / 1_000_000, 1).'M'],
                ['label' => 'Active vendors', 'value' => (string) Vendor::where('status', 'active')->count()],
                ['label' => 'Pending onboarding', 'value' => (string) Vendor::where('status', 'pending')->count()],
                ['label' => 'Inquiries (30d)', 'value' => number_format($inquiries)],
                ['label' => 'Conversion', 'value' => $inquiries ? round($converted * 100 / $inquiries, 1).'%' : '0%'],
                ['label' => 'Commission accrued', 'value' => 'EGP '.number_format($accrued / 1000, 1).'k'],
            ],
            'byCategory' => VendorCategory::withCount('vendors')->orderBy('sort_order')->get()
                ->map(fn ($category) => ['cat' => $category->name_en, 'count' => $category->vendors_count]),
            'onboarding' => Vendor::where('status', 'pending')->with('category', 'area')->latest()->take(20)->get()
                ->map(fn ($vendor) => [
                    'id' => $vendor->id,
                    'name' => $vendor->business_name,
                    'category' => $vendor->category->name_en ?? '',
                    'area' => $vendor->area->name_en ?? '',
                    'submitted' => $vendor->created_at->toDateString(),
                    'status' => $vendor->status,
                ]),
            'commission' => CommissionAgreement::with('vendor:id,business_name')->get()
                ->map(fn ($agreement) => [
                    'vendor' => $agreement->vendor->business_name ?? '',
                    'roi' => (bool) $agreement->roi_reached,
                    'cumulative' => (float) $agreement->cumulative_revenue,
                    'threshold' => (float) $agreement->roi_threshold,
                    'accrued' => (float) ($accruedByVendor[$agreement->vendor_id] ?? 0),
                ]),
        ]]);
    }

    public function approveVendor(Request $request, Vendor $vendor, AuditTrail $audit, ActivityNotifier $notifier, TransactionalOutbox $outbox)
    {
        $data = $request->validate([
            'commission_rate' => ['sometimes', 'numeric', 'between:0,100'],
            'roi_threshold' => ['sometimes', 'numeric', 'min:0'],
            // Marketing-spend recovery needs an attribution ledger that is not
            // implemented yet, so do not promise or silently approximate it.
            'roi_basis' => ['sometimes', 'in:attributed_revenue'],
            'verification_status' => ['sometimes', 'in:unverified,verified'],
            'reason' => ['sometimes', 'string', 'min:5', 'max:500'],
        ]);

        $vendor = DB::transaction(function () use ($request, $vendor, $data, $audit) {
            $vendor = Vendor::query()->with('area.city.governorate')->lockForUpdate()->findOrFail($vendor->id);
            abort_unless($vendor->status === 'pending', 409, 'Only a pending vendor can be approved.');
            abort_unless(
                $vendor->area?->is_active
                    && $vendor->area?->city?->is_active
                    && $vendor->area?->city?->governorate?->is_active
                    && $vendor->area?->city?->slug === config('marketplace.launch_city_slug'),
                422,
                'The vendor must belong to the active launch market.'
            );
            $threshold = (float) ($data['roi_threshold'] ?? 0);
            $roiReached = $threshold <= 0;
            $vendor->update([
                'status' => 'active',
                'verification_status' => $data['verification_status'] ?? 'verified',
                'published_at' => now(),
            ]);
            $vendor->commissionAgreement()->updateOrCreate([], [
                'commission_rate' => $data['commission_rate'] ?? 10.00,
                'roi_threshold' => $threshold,
                'roi_basis' => $data['roi_basis'] ?? 'attributed_revenue',
                'roi_reached' => $roiReached,
                'roi_reached_at' => $roiReached ? now() : null,
                'billing_active' => $roiReached,
                'effective_from' => now(),
            ]);
            $this->statusLog($vendor, $request->user()->id, 'pending', 'active', $data['reason'] ?? 'Approved');
            // Photos sent with the application were reviewed as part of it.
            $vendor->media()->where('moderation_status', 'pending')->get()->each(function (Media $media) use ($request) {
                $media->update(['moderation_status' => 'approved']);
                ModerationAction::create([
                    'moderator_id' => $request->user()->id,
                    'subject_type' => $media->getMorphClass(),
                    'subject_id' => $media->id,
                    'action' => 'approve',
                    'from_status' => 'pending',
                    'to_status' => 'approved',
                    'reason' => 'Approved with the vendor application.',
                ]);
            });
            if (! $vendor->media()->where('is_cover', true)->exists()) {
                $vendor->media()->where('moderation_status', 'approved')->where('type', 'image')
                    ->orderBy('sort_order')->orderBy('id')->limit(1)->update(['is_cover' => true]);
            }
            $audit->record('vendor.approved', $vendor, $request, [
                'from' => 'pending', 'to' => 'active', 'reason' => $data['reason'] ?? 'Approved',
                'commission_rate' => (float) ($data['commission_rate'] ?? 10),
                'roi_threshold' => $threshold,
            ]);

            return $vendor;
        }, 3);

        $this->tellVendor($notifier, $outbox, $vendor, 'vendor_approved',
            'تمت الموافقة على نشاطك في فرحنا',
            "مبروك! تمت الموافقة على {$vendor->business_name} وأصبح ظاهرًا للعرائس على فرحنا. ادخل لوحة التحكم لإضافة الباقات والمواعيد.",
        );

        return response()->json(['data' => $vendor->fresh('commissionAgreement')]);
    }

    public function rejectVendor(Request $request, Vendor $vendor, AuditTrail $audit, ActivityNotifier $notifier, TransactionalOutbox $outbox)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $vendor = DB::transaction(function () use ($request, $vendor, $data, $audit) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            abort_unless($vendor->status === 'pending', 409, 'Only a pending onboarding application can be rejected.');
            $vendor->update(['status' => 'rejected', 'published_at' => null, 'is_featured' => false]);
            $this->statusLog($vendor, $request->user()->id, 'pending', 'rejected', $data['reason']);
            $audit->record('vendor.rejected', $vendor, $request, [
                'from' => 'pending', 'to' => 'rejected', 'reason' => $data['reason'],
            ]);

            return $vendor;
        }, 3);

        $this->tellVendor($notifier, $outbox, $vendor, 'vendor_rejected',
            'طلب انضمامك لفرحنا يحتاج تعديل',
            "لم تتم الموافقة على {$vendor->business_name} حاليًا. السبب: {$data['reason']}\nيمكنك تعديل الطلب وإرساله مرة أخرى من صفحة الانضمام.",
        );

        return response()->json(['data' => $vendor]);
    }

    /** GET /admin/vendors/{vendor}/application — everything an admin needs to review a sign-up. */
    public function vendorApplication(Vendor $vendor)
    {
        $vendor->load('category:id,slug,name_en,name_ar', 'area:id,name_en,name_ar', 'user:id,name,email,phone');

        return response()->json(['data' => [
            'id' => $vendor->id,
            'business_name' => $vendor->business_name,
            'status' => $vendor->status,
            'source' => $vendor->source,
            'is_sample' => (bool) $vendor->is_sample,
            'category' => $vendor->category,
            'area' => $vendor->area,
            'address_line' => $vendor->address_line,
            'tagline' => $vendor->tagline,
            'description' => $vendor->description,
            'phone' => $vendor->phone,
            'whatsapp' => $vendor->whatsapp,
            'instagram' => $vendor->instagram,
            'website' => $vendor->website,
            'experience_years' => $vendor->experience_years,
            'min_price' => $vendor->min_price,
            'max_price' => $vendor->max_price,
            'owner' => $vendor->user?->only(['id', 'name', 'email', 'phone']),
            'submitted_at' => $vendor->created_at,
            'history' => VendorStatusLog::query()->where('vendor_id', $vendor->id)->latest('id')->take(10)
                ->get(['from_status', 'to_status', 'reason', 'created_at']),
            'media' => OwnerMediaResource::collection($vendor->media()->orderBy('sort_order')->orderBy('id')->get()),
        ]]);
    }

    /** PATCH /admin/vendors/{vendor}/sample — mark or unmark a demo listing. */
    public function setSample(Request $request, Vendor $vendor, AuditTrail $audit)
    {
        $data = $request->validate(['is_sample' => ['required', 'boolean']]);
        $vendor->update(['is_sample' => $data['is_sample']]);
        $audit->record('vendor.sample_changed', $vendor, $request, ['is_sample' => (bool) $data['is_sample']]);

        return response()->json(['data' => ['id' => $vendor->id, 'is_sample' => (bool) $vendor->is_sample]]);
    }

    public function vendors(Request $request)
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', 'in:pending,active,suspended,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sample' => ['sometimes', 'boolean'],
        ]);
        $rows = Vendor::with('category:id,name_en', 'area:id,name_en')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('business_name', 'like', '%'.$term.'%'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(array_key_exists('sample', $filters), fn ($query) => $query->where('is_sample', (bool) $filters['sample']))
            ->latest()->paginate($filters['per_page'] ?? 30)->withQueryString();
        $rows->through(fn ($vendor) => [
            'id' => $vendor->id,
            'name' => $vendor->business_name,
            'category' => $vendor->category->name_en ?? '',
            'area' => $vendor->area->name_en ?? '',
            'rating' => (float) $vendor->avg_rating,
            'status' => $vendor->status,
            'featured' => (bool) $vendor->is_featured,
            'is_sample' => (bool) $vendor->is_sample,
            'source' => $vendor->source,
            'submitted' => $vendor->created_at?->toDateString(),
        ]);

        return response()->json($rows);
    }

    public function toggleFeature(Request $request, Vendor $vendor, AuditTrail $audit)
    {
        $data = $request->validate([
            'featured' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $vendor = DB::transaction(function () use ($request, $vendor, $data, $audit) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            abort_unless($vendor->status === 'active', 409, 'Only an active vendor can be featured.');
            $vendor->update(['is_featured' => $data['featured']]);
            $audit->record('vendor.featured_changed', $vendor, $request, [
                'featured' => (bool) $data['featured'], 'reason' => $data['reason'],
            ]);

            return $vendor;
        }, 3);

        return response()->json(['data' => ['id' => $vendor->id, 'featured' => (bool) $vendor->is_featured]]);
    }

    public function toggleSuspend(Request $request, Vendor $vendor, AuditTrail $audit)
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $vendor = DB::transaction(function () use ($request, $vendor, $data, $audit) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $allowed = ($vendor->status === 'active' && $data['status'] === 'suspended')
                || ($vendor->status === 'suspended' && $data['status'] === 'active');
            abort_unless($allowed, 409, 'That vendor status transition is not allowed.');
            $from = $vendor->status;
            $vendor->update([
                'status' => $data['status'],
                'is_featured' => $data['status'] === 'active' ? $vendor->is_featured : false,
            ]);
            $this->statusLog($vendor, $request->user()->id, $from, $data['status'], $data['reason']);
            $audit->record('vendor.status_changed', $vendor, $request, [
                'from' => $from, 'to' => $data['status'], 'reason' => $data['reason'],
            ]);

            return $vendor;
        }, 3);

        return response()->json(['data' => ['id' => $vendor->id, 'status' => $vendor->status]]);
    }

    /** In-app notice plus an email, so the vendor hears back even if they are not logged in. */
    private function tellVendor(ActivityNotifier $notifier, TransactionalOutbox $outbox, Vendor $vendor, string $kind, string $title, string $body): void
    {
        $user = $vendor->user;
        if (! $user) {
            return;
        }
        try {
            $notifier->user($user, $kind, $title, $body, '/join', 'vendor', $vendor->id);
            if ($user->email) {
                $outbox->email($user->email, $title, $body, $user->id, 'transactional', $kind.':'.$vendor->id.':'.now()->timestamp);
            }
        } catch (\Throwable $error) {
            report($error);
        }
    }

    private function statusLog(Vendor $vendor, int $actorId, ?string $from, string $to, string $reason): void
    {
        VendorStatusLog::create([
            'vendor_id' => $vendor->id,
            'changed_by' => $actorId,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => mb_substr($reason, 0, 255),
        ]);
    }
}
