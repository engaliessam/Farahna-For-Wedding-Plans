<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInquiryRequest;
use App\Http\Resources\InquiryResource;
use App\Models\Inquiry;
use App\Models\Vendor;
use App\Services\Notifier;
use App\Services\VendorCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InquiryController extends Controller
{
    /** List the current user's inquiries (or a vendor's incoming inquiries). */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:new,contacted,quoted,accepted,declined,converted,closed'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $query = Inquiry::query()->with([
            'vendor:id,business_name,slug',
            'quote.latestVersion:id,quote_id,version,event_date,time_slot,starts_at,ends_at,guest_count,total_amount,deposit_amount,currency,terms_snapshot,valid_until,sent_at,accepted_at',
        ])->latest();

        if ($request->user()->role === 'vendor') {
            $query->whereHas('vendor', fn ($v) => $v->where('user_id', $request->user()->id));
        } else {
            $query->where('user_id', $request->user()->id);
        }

        $query->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));

        return InquiryResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    /** Create a lead. Date-availability is checked before persisting. */
    public function store(StoreInquiryRequest $request, Notifier $notifier, VendorCalendar $calendar)
    {
        $data = $request->validated();
        $requestHash = $this->requestHash($data);
        $created = false;

        $inquiry = DB::transaction(function () use ($request, $data, $requestHash, $calendar, $notifier, &$created) {
            $idempotencyKey = $data['idempotency_key'] ?? null;
            if ($idempotencyKey) {
                $existing = Inquiry::query()
                    ->where('user_id', $request->user()->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => ['This idempotency key was already used for a different inquiry.'],
                        ]);
                    }

                    return $existing;
                }
            }

            $vendor = Vendor::query()
                ->publiclyVisible()
                ->whereKey($data['vendor_id'])
                ->lockForUpdate()
                ->first();
            if (! $vendor) {
                throw ValidationException::withMessages([
                    'vendor_id' => ['The selected vendor is not available in the marketplace.'],
                ]);
            }
            if (! empty($data['package_id']) && ! $vendor->packages()
                ->whereKey($data['package_id'])->where('is_active', true)->lockForUpdate()->first()) {
                throw ValidationException::withMessages([
                    'package_id' => ['The selected package is not an active package for this vendor.'],
                ]);
            }

            // Once a vendor publishes a date, customers can only select a currently
            // bookable slot. Flexible enquiries and unpublished dates remain valid.
            if (! empty($data['event_date']) && $data['time_slot'] !== 'flexible'
                && $calendar->hasPublishedSchedule($data['vendor_id'], $data['event_date'])) {
                abort_unless(
                    $calendar->selectedTimeIsBookable($data['vendor_id'], $data['event_date'], $data['time_slot']),
                    409,
                    'The selected date and time are no longer available.'
                );
            }

            $attributes = [
                ...$data,
                'reference' => 'INQ-'.strtoupper(Str::random(16)),
                'user_id' => $request->user()->id,
                'status' => 'new',
                'request_hash' => $requestHash,
                'contact_consent_at' => now(),
                'contact_consent_version' => 'marketplace-contact-v1',
                'contact_consent_purpose' => 'Share verified contact with the selected vendor for this inquiry.',
            ];
            unset($attributes['contact_consent']);

            $inquiry = $idempotencyKey
                ? Inquiry::firstOrCreate(
                    ['user_id' => $request->user()->id, 'idempotency_key' => $idempotencyKey],
                    $attributes,
                )
                : Inquiry::create($attributes);

            $created = $inquiry->wasRecentlyCreated;
            if (! $created && ! hash_equals((string) $inquiry->request_hash, $requestHash)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => ['This idempotency key was already used for a different inquiry.'],
                ]);
            }

            if ($created) {
                $when = $inquiry->event_date?->toDateString() ?? 'a flexible date';
                $guests = $inquiry->guest_count ? ", ~{$inquiry->guest_count} guests" : '';
                $notifier->whatsapp(
                    $vendor->whatsapp ?: $vendor->phone,
                    "New Farahna inquiry {$inquiry->reference}: {$inquiry->event_type} on {$when}{$guests}. "
                    ."Contact: {$inquiry->contact_phone}. Open your Farahna console to reply.",
                    $vendor->user,
                    'optional',
                    'inquiry-created:'.$inquiry->id.':whatsapp',
                );
            }

            return $inquiry;
        }, 3);

        $response = response()->json(
            ['data' => (new InquiryResource($inquiry->load('vendor:id,business_name,slug')))->resolve($request)],
            $created ? 201 : 200,
        );
        if (! $created) {
            $response->headers->set('Idempotent-Replayed', 'true');
        }

        return $response;
    }

    private function requestHash(array $data): string
    {
        $canonical = [
            'vendor_id' => (int) $data['vendor_id'],
            'package_id' => isset($data['package_id']) ? (int) $data['package_id'] : null,
            'event_type' => $data['event_type'],
            'event_date' => isset($data['event_date']) ? Carbon::parse($data['event_date'])->toDateString() : null,
            'time_slot' => $data['time_slot'],
            'guest_count' => isset($data['guest_count']) ? (int) $data['guest_count'] : null,
            'budget_min' => isset($data['budget_min']) ? number_format((float) $data['budget_min'], 2, '.', '') : null,
            'budget_max' => isset($data['budget_max']) ? number_format((float) $data['budget_max'], 2, '.', '') : null,
            'message' => $data['message'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'contact_consent' => (bool) ($data['contact_consent'] ?? false),
            'source' => $data['source'],
        ];

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
