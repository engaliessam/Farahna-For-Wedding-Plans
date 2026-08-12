<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\ReviewEligibility;
use App\Models\Vendor;
use App\Services\ActivityNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Verified reviews with aspect ratings (Deliverable 3 §8). */
class ReviewController extends Controller
{
    public function index(Request $request, Vendor $vendor)
    {
        return Review::where('vendor_id', $vendor->id)
            ->where('is_published', true)
            ->with('user:id,name')
            ->when($request->query('rating'), fn ($q, $r) => $q->where('rating', $r))
            ->when($request->query('sort') === '-helpful', fn ($q) => $q->orderByDesc('helpful_count'), fn ($q) => $q->latest())
            ->paginate(10);
    }

    public function store(Request $request, Vendor $vendor, ActivityNotifier $notifications)
    {
        $data = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'rating_service' => ['nullable', 'integer', 'between:1,5'],
            'rating_value' => ['nullable', 'integer', 'between:1,5'],
            'rating_quality' => ['nullable', 'integer', 'between:1,5'],
            'rating_punctuality' => ['nullable', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:150'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $review = DB::transaction(function () use ($data, $request, $vendor) {
            $eligibility = ReviewEligibility::query()
                ->where('booking_id', $data['booking_id'])
                ->where('reviewer_id', $request->user()->id)
                ->where('vendor_id', $vendor->id)
                ->lockForUpdate()->first();
            abort_unless($eligibility, 404, 'Review eligibility was not found.');
            abort_if($eligibility->consumed_at, 409, 'This booking has already been reviewed.');

            $review = Review::create([
                ...$data, 'review_eligibility_id' => $eligibility->id,
                'user_id' => $request->user()->id, 'vendor_id' => $vendor->id,
                'is_verified' => true, 'is_published' => true,
            ]);
            $eligibility->update(['consumed_at' => now()]);

            return $review;
        }, 3);
        $this->syncVendorStats($vendor);
        $notifications->user($vendor->user, 'review_received', 'New verified review', "A customer left a {$review->rating}-star review for {$vendor->business_name}.", '/dashboard?section=reviews', 'review', $review->id);

        return response()->json(['data' => $review->load(['user:id,name', 'vendor:id,business_name'])], 201);
    }

    public function eligibilities(Request $request)
    {
        return response()->json(['data' => ReviewEligibility::query()
            ->where('reviewer_id', $request->user()->id)
            ->with(['vendor:id,business_name,slug', 'booking:id,reference,event_date,status', 'review'])
            ->latest('eligible_at')
            ->get()]);
    }

    public function vendorReviews(Request $request)
    {
        return Review::query()
            ->whereHas('vendor', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['user:id,name', 'vendor:id,business_name', 'booking:id,reference,event_date'])
            ->latest()
            ->paginate(20);
    }

    public function respond(Request $request, Review $review, ActivityNotifier $notifications)
    {
        abort_unless($review->vendor->user_id === $request->user()->id, 404);
        abort_if(! $review->is_published, 409, 'A hidden review cannot receive a public response.');
        $data = $request->validate(['response' => ['required', 'string', 'min:2', 'max:2000']]);
        $review->update(['response' => $data['response'], 'responded_at' => now()]);
        $notifications->user($review->user, 'review_response', 'Vendor responded to your review', "{$review->vendor->business_name} responded to your verified review.", '/account?section=reviews', 'review', $review->id);

        return response()->json(['data' => $review->fresh()->load(['user:id,name', 'vendor:id,business_name'])]);
    }

    public function moderation(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);

        return Review::query()
            ->with(['user:id,name', 'vendor:id,business_name', 'booking:id,reference,event_date'])
            ->when($request->has('published'), fn ($query) => $query->where('is_published', $request->boolean('published')))
            ->latest()
            ->paginate(30);
    }

    public function moderate(Request $request, Review $review, ActivityNotifier $notifications)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'is_published' => ['required', 'boolean'],
            'reason' => ['required_if:is_published,false', 'nullable', 'string', 'min:10', 'max:500'],
        ]);
        $review->update(['is_published' => $data['is_published']]);
        $this->syncVendorStats($review->vendor);
        if (! $data['is_published']) {
            $notifications->user($review->user, 'review_moderated', 'Review hidden by moderation', $data['reason'], '/account?section=reviews', 'review', $review->id);
        }

        return response()->json(['data' => $review->fresh()->load(['user:id,name', 'vendor:id,business_name'])]);
    }

    private function syncVendorStats(Vendor $vendor): void
    {
        $published = $vendor->reviews()->where('is_published', true);
        $vendor->update([
            'avg_rating' => round((float) $published->avg('rating'), 2),
            'reviews_count' => $published->count(),
        ]);
    }
}
