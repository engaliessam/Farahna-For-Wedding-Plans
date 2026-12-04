<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewEligibilityResource;
use App\Http\Resources\ReviewResource;
use App\Models\Booking;
use App\Models\ModerationAction;
use App\Models\Review;
use App\Models\ReviewEligibility;
use App\Models\Vendor;
use App\Services\ActivityNotifier;
use App\Services\Ai\ReviewInsights;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Verified reviews with aspect ratings (Deliverable 3 §8). */
class ReviewController extends Controller
{
    public function index(Request $request, Vendor $vendor)
    {
        Vendor::query()->publiclyVisible()->whereKey($vendor->id)->firstOrFail();
        $filters = $request->validate([
            'rating' => ['sometimes', 'integer', 'between:1,5'],
            'sort' => ['sometimes', 'in:latest,-helpful'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return ReviewResource::collection(Review::where('vendor_id', $vendor->id)
            ->where('is_published', true)
            ->where('is_verified', true)
            ->with('user:id,name')
            ->when($filters['rating'] ?? null, fn ($query, $rating) => $query->where('rating', $rating))
            ->when(($filters['sort'] ?? 'latest') === '-helpful', fn ($query) => $query->orderByDesc('helpful_count'), fn ($query) => $query->latest())
            ->paginate($filters['per_page'] ?? 10)->withQueryString());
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
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            $eligibility = ReviewEligibility::query()
                ->where('booking_id', $data['booking_id'])
                ->where('reviewer_id', $request->user()->id)
                ->where('vendor_id', $vendor->id)
                ->lockForUpdate()->first();
            abort_unless($eligibility, 404, 'Review eligibility was not found.');
            abort_if($eligibility->consumed_at, 409, 'This booking has already been reviewed.');
            $booking = Booking::query()->lockForUpdate()->findOrFail($data['booking_id']);
            abort_unless(
                $booking->status === 'completed'
                    && $booking->event_date?->isPast()
                    && (float) $booking->amount_paid > 0,
                409,
                'A review is available only after a paid event has been completed.'
            );

            $review = Review::create([
                ...$data, 'review_eligibility_id' => $eligibility->id,
                'user_id' => $request->user()->id, 'vendor_id' => $vendor->id,
                'is_verified' => true, 'is_published' => true,
            ]);
            $eligibility->update(['consumed_at' => now()]);
            $this->syncVendorStats($vendor);

            return $review;
        }, 3);
        try {
            $notifications->user($vendor->user, 'review_received', 'New verified review', "A customer left a {$review->rating}-star review for {$vendor->business_name}.", '/dashboard?section=reviews', 'review', $review->id);
        } catch (\Throwable $error) {
            report($error);
        }

        return (new ReviewResource($review->load('user:id,name')))->response()->setStatusCode(201);
    }

    public function eligibilities(Request $request)
    {
        $filters = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return ReviewEligibilityResource::collection(ReviewEligibility::query()
            ->where('reviewer_id', $request->user()->id)
            ->with(['vendor:id,business_name,slug', 'booking:id,reference,event_date,status', 'review.user:id,name'])
            ->latest('eligible_at')
            ->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function vendorReviews(Request $request)
    {
        return ReviewResource::collection(Review::query()
            ->whereHas('vendor', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['user:id,name', 'vendor:id,business_name', 'booking:id,reference,event_date'])
            ->latest()
            ->paginate(20));
    }

    public function respond(Request $request, Review $review, ActivityNotifier $notifications)
    {
        abort_unless($review->vendor->user_id === $request->user()->id, 404);
        abort_if(! $review->is_published, 409, 'A hidden review cannot receive a public response.');
        $data = $request->validate(['response' => ['required', 'string', 'min:2', 'max:2000']]);
        $review->update(['response' => $data['response'], 'responded_at' => now()]);
        $notifications->user($review->user, 'review_response', 'Vendor responded to your review', "{$review->vendor->business_name} responded to your verified review.", '/account?section=reviews', 'review', $review->id);

        return new ReviewResource($review->fresh()->load('user:id,name'));
    }

    public function moderation(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);

        $reviews = Review::query()
            ->with(['user:id,name,created_at', 'vendor:id,business_name', 'booking:id,reference,event_date'])
            ->when($request->has('published'), fn ($query) => $query->where('is_published', $request->boolean('published')))
            ->latest()
            ->paginate(30);

        // Rule-based fake-review risk for the moderation queue (AI_FEATURES.md #6).
        $insights = app(ReviewInsights::class);
        $reviews->getCollection()->each(fn (Review $review) => $review->setAttribute('ai_risk', $insights->risk($review)));

        return ReviewResource::collection($reviews);
    }

    public function moderate(Request $request, Review $review, ActivityNotifier $notifications, AuditTrail $audit)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'is_published' => ['required', 'boolean'],
            'reason' => ['required_if:is_published,false', 'nullable', 'string', 'min:10', 'max:500'],
        ]);
        $from = $review->is_published ? 'published' : 'hidden';
        $review = DB::transaction(function () use ($request, $review, $data, $from, $audit) {
            $review = Review::query()->lockForUpdate()->findOrFail($review->id);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($review->vendor_id);
            $review->update(['is_published' => $data['is_published']]);
            ModerationAction::create([
                'moderator_id' => $request->user()->id,
                'subject_type' => $review->getMorphClass(),
                'subject_id' => $review->id,
                'action' => $data['is_published'] ? 'publish' : 'hide',
                'from_status' => $from,
                'to_status' => $data['is_published'] ? 'published' : 'hidden',
                'reason' => $data['reason'] ?? 'Republished after moderator review.',
            ]);
            $audit->record('review.moderated', $review, $request, [
                'from' => $from,
                'to' => $data['is_published'] ? 'published' : 'hidden',
                'reason' => $data['reason'] ?? null,
            ]);
            $this->syncVendorStats($vendor);

            return $review;
        }, 3);
        if (! $data['is_published']) {
            try {
                $notifications->user($review->user, 'review_moderated', 'Review hidden by moderation', $data['reason'], '/account?section=reviews', 'review', $review->id);
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return new ReviewResource($review->fresh()->load('user:id,name'));
    }

    private function syncVendorStats(Vendor $vendor): void
    {
        $published = $vendor->reviews()->where('is_published', true)->where('is_verified', true)
            ->selectRaw('COUNT(*) AS aggregate_count, COALESCE(AVG(rating), 0) AS aggregate_average')
            ->first();
        $vendor->update([
            'avg_rating' => round((float) $published->aggregate_average, 2),
            'reviews_count' => (int) $published->aggregate_count,
        ]);
    }
}
