<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OtpDeliveryException;
use App\Http\Controllers\Controller;
use App\Http\Resources\OwnerMediaResource;
use App\Models\Area;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorStatusLog;
use App\Services\ActivityNotifier;
use App\Services\AuditTrail;
use App\Services\IdentityNormalizer;
use App\Services\OtpSender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Self-service vendor sign-up. A vendor account submits its business, proves
 * the business phone with a one-time code, adds photos, and waits as "pending"
 * until an admin approves or rejects it. A rejected application can be fixed
 * and sent again.
 */
class VendorApplicationController extends Controller
{
    /** GET /vendor/application — the caller's application (if any) plus the form's choices. */
    public function show(Request $request): JsonResponse
    {
        $vendor = $this->ownVendor($request);

        return response()->json([
            'data' => $vendor ? $this->payload($vendor) : null,
            'options' => [
                'categories' => VendorCategory::query()->orderBy('sort_order')
                    ->get(['id', 'slug', 'name_en', 'name_ar']),
                'areas' => Area::query()->tap(fn (Builder $query) => $this->launchAreas($query))
                    ->orderBy('name_en')->get(['id', 'name_en', 'name_ar']),
                'media_limit' => (int) config('marketplace.application_media_limit', 12),
            ],
        ]);
    }

    /** POST /vendor/application/phone-otp — send a code to the business phone. */
    public function requestPhoneOtp(Request $request, OtpSender $otp, IdentityNormalizer $normalizer): JsonResponse
    {
        $request->merge(['phone' => $normalizer->phone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+?\d{8,15}$/'],
            'channel' => ['sometimes', 'in:sms,whatsapp'],
        ]);

        try {
            $meta = $otp->sendVendorPhone($data['phone'], $data['channel'] ?? 'sms');
        } catch (OtpDeliveryException $exception) {
            report($exception);

            return response()->json([
                'message' => 'The verification code could not be sent right now. Please try again shortly.',
            ], 503);
        }

        return response()->json(array_merge(['message' => 'Verification code sent.'], $meta));
    }

    /** POST /vendor/application — create a pending business profile. */
    public function store(
        Request $request,
        OtpSender $otp,
        IdentityNormalizer $normalizer,
        ActivityNotifier $notifier,
        AuditTrail $audit,
    ): JsonResponse {
        abort_if($this->ownVendor($request) !== null, 409, 'This account already has a business profile.');
        $data = $this->validated($request, $normalizer, requirePhone: true);

        abort_unless($otp->verifyVendorPhone($data['phone'], $data['code']), 422, 'Invalid or expired verification code.');
        unset($data['code']);

        $vendor = DB::transaction(function () use ($request, $data, $audit) {
            $vendor = Vendor::create($data + [
                'user_id' => $request->user()->id,
                'slug' => $this->uniqueSlug($data['business_name']),
                'email' => $request->user()->email,
                'status' => 'pending',
                'verification_status' => 'unverified',
                'source' => 'self_signup',
                'is_sample' => false,
                'currency' => config('marketplace.currency', 'EGP'),
            ]);
            $this->log($vendor, $request->user()->id, null, 'pending', 'Application submitted');
            $audit->record('vendor.application_submitted', $vendor, $request, ['to' => 'pending']);

            return $vendor;
        }, 3);

        $this->tellAdmins($notifier, $vendor, 'New vendor application', "{$vendor->business_name} applied to join Farahna.");

        return response()->json(['data' => $this->payload($vendor)], 201);
    }

    /**
     * PUT /vendor/application — edit while pending, or fix and resend after a
     * rejection. Changing the business phone needs a fresh code.
     */
    public function update(
        Request $request,
        OtpSender $otp,
        IdentityNormalizer $normalizer,
        ActivityNotifier $notifier,
        AuditTrail $audit,
    ): JsonResponse {
        $vendor = $this->ownVendor($request);
        abort_unless($vendor, 404, 'No application found.');
        abort_unless(in_array($vendor->status, ['pending', 'rejected'], true), 409, 'Approved profiles are edited from the vendor console.');

        $data = $this->validated($request, $normalizer, requirePhone: false);
        $phoneChanged = isset($data['phone']) && $data['phone'] !== $vendor->phone;
        if ($phoneChanged) {
            abort_unless(isset($data['code']) && $otp->verifyVendorPhone($data['phone'], $data['code']), 422, 'Verify the new phone number with the code we sent.');
        }
        unset($data['code']);

        $resubmitted = $vendor->status === 'rejected';
        $vendor = DB::transaction(function () use ($request, $vendor, $data, $resubmitted, $audit) {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            if ($resubmitted) {
                $data['status'] = 'pending';
            }
            $vendor->update($data);
            if ($resubmitted) {
                $this->log($vendor, $request->user()->id, 'rejected', 'pending', 'Application resubmitted');
                $audit->record('vendor.application_resubmitted', $vendor, $request, ['from' => 'rejected', 'to' => 'pending']);
            }

            return $vendor;
        }, 3);

        if ($resubmitted) {
            $this->tellAdmins($notifier, $vendor, 'Vendor application resubmitted', "{$vendor->business_name} updated their application after a rejection.");
        }

        return response()->json(['data' => $this->payload($vendor)]);
    }

    private function validated(Request $request, IdentityNormalizer $normalizer, bool $requirePhone): array
    {
        foreach (['phone', 'whatsapp'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => $normalizer->phone($request->input($field))]);
            }
        }
        $required = $requirePhone ? 'required' : 'sometimes';

        $data = $request->validate([
            'business_name' => [$required, 'string', 'min:2', 'max:180'],
            'category_id' => [$required, 'integer', 'exists:vendor_categories,id'],
            'area_id' => [$required, 'integer', 'exists:areas,id'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'phone' => [$required, 'string', 'regex:/^\+?\d{8,15}$/'],
            'code' => [$requirePhone ? 'required' : 'nullable', 'string', 'regex:/^\d{6}$/'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?\d{8,15}$/'],
            'instagram' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'url', 'max:255'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:80'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'gte:min_price'],
        ]);

        if (isset($data['area_id'])) {
            abort_unless(
                Area::query()->whereKey($data['area_id'])->tap(fn (Builder $query) => $this->launchAreas($query))->exists(),
                422,
                'Farahna currently serves the Mansoura market only.'
            );
        }

        return $data;
    }

    private function launchAreas(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('city', fn (Builder $city) => $city
                ->where('slug', config('marketplace.launch_city_slug'))
                ->where('is_active', true)
                ->whereHas('governorate', fn (Builder $governorate) => $governorate->where('is_active', true)));
    }

    private function ownVendor(Request $request): ?Vendor
    {
        return Vendor::query()->where('user_id', $request->user()->id)->first();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 150, '') ?: 'vendor';
        $slug = $base;
        while (Vendor::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }

    private function log(Vendor $vendor, int $actorId, ?string $from, string $to, string $reason): void
    {
        VendorStatusLog::create([
            'vendor_id' => $vendor->id,
            'changed_by' => $actorId,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => mb_substr($reason, 0, 255),
        ]);
    }

    private function tellAdmins(ActivityNotifier $notifier, Vendor $vendor, string $title, string $body): void
    {
        try {
            $notifier->admins('vendor_application', $title, $body, '/admin?section=vendor-onboarding', 'vendor', $vendor->id);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public static function rejectionReason(Vendor $vendor): ?string
    {
        if ($vendor->status !== 'rejected') {
            return null;
        }

        return VendorStatusLog::query()->where('vendor_id', $vendor->id)
            ->where('to_status', 'rejected')->latest('id')->value('reason');
    }

    private function payload(Vendor $vendor): array
    {
        $vendor->loadMissing('category', 'area');

        return [
            'id' => $vendor->id,
            'slug' => $vendor->slug,
            'business_name' => $vendor->business_name,
            'category_id' => $vendor->category_id,
            'category' => $vendor->category?->only(['id', 'slug', 'name_en', 'name_ar']),
            'area_id' => $vendor->area_id,
            'area' => $vendor->area?->only(['id', 'name_en', 'name_ar']),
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
            'status' => $vendor->status,
            'rejection_reason' => self::rejectionReason($vendor),
            'submitted_at' => $vendor->created_at,
            'media' => OwnerMediaResource::collection($vendor->media()->orderBy('sort_order')->orderBy('id')->get()),
        ];
    }
}
