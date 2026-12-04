<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Services\Ai\AiClient;
use App\Services\Ai\BudgetSplitter;
use App\Services\Ai\ReviewInsights;
use App\Services\Ai\TryOnService;
use App\Services\Ai\WeddingPlanner;
use App\Services\Ai\WeddingTimeline;
use Illuminate\Http\Request;

/** Public, customer-facing AI tools (planner, budget, timeline, review summary). */
class AiController extends Controller
{
    /** GET /ai/status: lets the UI show or hide "AI" labels. */
    public function status(AiClient $ai, TryOnService $tryOn)
    {
        return response()->json(['data' => ['enabled' => $ai->enabled(), 'try_on' => $tryOn->enabled()]]);
    }

    /** POST /ai/try-on: dress virtual try-on (#3). The customer photo is never stored. */
    public function tryOn(Request $request, TryOnService $tryOn)
    {
        if (! $tryOn->enabled()) {
            return response()->json(['message' => 'Virtual try-on is not available yet.', 'code' => 'not_configured'], 503);
        }

        $data = $request->validate([
            'person_image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192', 'dimensions:min_width=256,min_height=256'],
            'media_id' => ['required', 'integer'],
            'consent' => ['accepted'],
        ]);

        $garment = $tryOn->garmentFor((int) $data['media_id']);
        if (! $garment) {
            return response()->json(['message' => 'Pick a dress photo from a dress shop.', 'code' => 'not_a_dress'], 422);
        }

        $userId = (int) $request->user()->id;
        if (! $tryOn->consumeQuota($userId)) {
            return response()->json(['message' => 'You have used all your try-ons for today. Come back tomorrow.', 'code' => 'daily_limit'], 429);
        }

        $result = $tryOn->run($request->file('person_image'), $garment, $userId);
        if (isset($result['error'])) {
            $tryOn->refundQuota($userId);
            return response()->json(['message' => $result['status'] === 502 ? 'Try-on is not available right now. Please try again later.' : 'This dress photo is not available.', 'code' => $result['error']], $result['status']);
        }

        return response()->json(['data' => ['image' => $result['image'], 'remaining' => $tryOn->remaining($userId)]]);
    }

    /** POST /ai/planner: one chat turn of the wedding planner (#1). */
    public function planner(Request $request, WeddingPlanner $planner)
    {
        $data = $request->validate([
            'messages' => ['present', 'array', 'max:40'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:4000'],
            'brief' => ['sometimes', 'array'],
            'brief.budget' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'brief.guests' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'brief.wedding_date' => ['nullable', 'date'],
            'brief.area_id' => ['nullable', 'integer'],
            'brief.categories' => ['nullable', 'array'],
            'brief.categories.*' => ['string', 'in:hall,photography,makeup,dress'],
            'locale' => ['sometimes', 'in:ar,en'],
        ]);

        return response()->json(['data' => $planner->turn(
            $request,
            $data['messages'],
            $data['brief'] ?? [],
            $data['locale'] ?? ($request->getPreferredLanguage(['ar', 'en']) ?? 'ar'),
        )]);
    }

    /** POST /ai/budget: instant EGP budget split (#2). */
    public function budget(Request $request, BudgetSplitter $splitter)
    {
        $data = $request->validate([
            'budget' => ['required', 'integer', 'min:10000', 'max:50000000'],
            'guests' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['string', 'in:hall,photography,makeup,dress'],
        ]);

        return response()->json(['data' => $splitter->split(
            (int) $data['budget'],
            isset($data['guests']) ? (int) $data['guests'] : null,
            $data['categories'] ?? null,
            isset($data['area_id']) ? (int) $data['area_id'] : null,
        )]);
    }

    /** POST /ai/timeline: dated wedding checklist incl. katb el-ketab and henna (#8). */
    public function timeline(Request $request, WeddingTimeline $timeline)
    {
        $data = $request->validate([
            'wedding_date' => ['required', 'date', 'after_or_equal:today', 'before:+5 years'],
            'katb_date' => ['nullable', 'date', 'before_or_equal:wedding_date'],
            'henna_date' => ['nullable', 'date', 'before_or_equal:wedding_date'],
        ]);

        return response()->json(['data' => $timeline->build($data['wedding_date'], $data['katb_date'] ?? null, $data['henna_date'] ?? null)]);
    }

    /** GET /vendors/{vendor}/reviews/summary (#6). */
    public function reviewSummary(Request $request, Vendor $vendor, ReviewInsights $insights)
    {
        Vendor::query()->publiclyVisible()->whereKey($vendor->id)->firstOrFail();

        return response()->json(['data' => $insights->summary($request, $vendor)]);
    }
}
