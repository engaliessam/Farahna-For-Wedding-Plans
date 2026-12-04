<?php

namespace App\Services\Ai;

use App\Models\Review;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Review summaries for vendor pages and fake-review risk scoring for admins
 * (feature #6). Risk scoring is rule-based and always on; Claude adds an
 * optional second opinion. Nothing is ever deleted automatically.
 */
class ReviewInsights
{
    public const MIN_REVIEWS_FOR_SUMMARY = 3;

    public function __construct(private readonly AiClient $ai) {}

    /** Public summary, cached until the vendor's review set changes. */
    public function summary(Request $request, Vendor $vendor): array
    {
        $reviews = Review::query()->where('vendor_id', $vendor->id)
            ->where('is_published', true)->where('is_verified', true)
            ->whereNotNull('comment')->latest()->limit(60)
            ->get(['id', 'rating', 'title', 'comment', 'updated_at']);

        $empty = ['ai' => false, 'summary' => null, 'pros' => [], 'cons' => [], 'based_on' => $reviews->count()];
        if ($reviews->count() < self::MIN_REVIEWS_FOR_SUMMARY || ! $this->ai->enabled()) {
            return $empty;
        }

        $key = 'ai-review-summary:'.$vendor->id.':'.md5($reviews->map(fn ($review) => $review->id.'@'.$review->updated_at)->implode(','));

        $cached = Cache::get($key);
        if ($cached) {
            return $cached;
        }

        // Summaries are shared by every visitor, so they count against a
        // single per-vendor budget instead of the visitor's quota.
        $vendorKey = 'ai-review-summary-runs:'.now()->toDateString().':'.$vendor->id;
        Cache::add($vendorKey, 0, now()->endOfDay());
        if ((int) Cache::increment($vendorKey) > 3) {
            return $empty;
        }

        $system = <<<'PROMPT'
        You summarise customer reviews of a wedding vendor in Mansoura, Egypt for Farahna.
        - summary_ar: 2-3 sentences in clear Arabic that brides understand; summary_en: the same in English.
        - pros and cons: up to 4 short chips each (2-4 words), in both languages, only themes that appear in more than one review
          (or one strongly-worded review if there are fewer than 6). Empty array if none.
        - Be balanced and factual. Do not quote names, phone numbers or prices. Do not invent anything not in the reviews.
        PROMPT;

        $chip = ['type' => 'object', 'properties' => ['ar' => ['type' => 'string'], 'en' => ['type' => 'string']], 'required' => ['ar', 'en'], 'additionalProperties' => false];
        $result = $this->ai->json('review_summary', $system, [[
            'role' => 'user',
            'content' => json_encode($reviews->map(fn ($review) => [
                'rating' => $review->rating,
                'title' => $review->title,
                'comment' => Str::limit((string) $review->comment, 700),
            ])->all(), JSON_UNESCAPED_UNICODE),
        ]], [
            'type' => 'object',
            'properties' => [
                'summary_ar' => ['type' => 'string'],
                'summary_en' => ['type' => 'string'],
                'pros' => ['type' => 'array', 'items' => $chip],
                'cons' => ['type' => 'array', 'items' => $chip],
            ],
            'required' => ['summary_ar', 'summary_en', 'pros', 'cons'],
            'additionalProperties' => false,
        ], maxTokens: 2000, effort: 'low', context: ['vendor_id' => $vendor->id]);

        if (! $result) {
            return $empty;
        }

        $summary = [
            'ai' => true,
            'summary' => ['ar' => $result['summary_ar'], 'en' => $result['summary_en']],
            'pros' => array_slice($result['pros'], 0, 4),
            'cons' => array_slice($result['cons'], 0, 4),
            'based_on' => $reviews->count(),
        ];
        Cache::put($key, $summary, now()->addDays(14));

        return $summary;
    }

    /**
     * Rule-based fake-review risk, 0-100, with readable reasons.
     *
     * @return array{score: int, level: string, reasons: array<int, string>}
     */
    public function risk(Review $review): array
    {
        $score = 0;
        $reasons = [];
        $review->loadMissing('user:id,created_at');
        $comment = trim((string) $review->comment);

        if (! $review->booking_id) {
            $score += 30;
            $reasons[] = 'No linked Farahna booking';
        }
        if ($review->user?->created_at && $review->created_at && $review->user->created_at->diffInHours($review->created_at) < 48) {
            $score += 20;
            $reasons[] = 'Account created less than 2 days before the review';
        }
        if (in_array((int) $review->rating, [1, 5], true) && mb_strlen($comment) < 25) {
            $score += 15;
            $reasons[] = 'Extreme rating with very short text';
        }

        $burst = Review::query()->where('vendor_id', $review->vendor_id)->whereKeyNot($review->id)
            ->whereBetween('created_at', [$review->created_at?->copy()->subDay(), $review->created_at?->copy()->addDay()])
            ->count();
        if ($burst >= 3) {
            $score += 20;
            $reasons[] = "{$burst} other reviews for this vendor within 24 hours";
        }

        $sameDay = Review::query()->where('user_id', $review->user_id)->whereKeyNot($review->id)
            ->whereDate('created_at', $review->created_at?->toDateString())->count();
        if ($sameDay >= 2) {
            $score += 15;
            $reasons[] = "Reviewer posted {$sameDay} other reviews the same day";
        }

        if (mb_strlen($comment) >= 20) {
            $normal = $this->normalise($comment);
            $duplicate = Review::query()->whereKeyNot($review->id)->whereNotNull('comment')
                ->where('created_at', '>=', now()->subMonths(6))->latest()->limit(300)->pluck('comment')
                ->first(function ($other) use ($normal) {
                    similar_text($normal, $this->normalise((string) $other), $percent);

                    return $percent >= 85;
                });
            if ($duplicate !== null) {
                $score += 30;
                $reasons[] = 'Text is nearly identical to another review';
            }
        }

        $score = min(100, $score);

        return [
            'score' => $score,
            'level' => $score >= 60 ? 'high' : ($score >= 30 ? 'medium' : 'low'),
            'reasons' => $reasons,
        ];
    }

    /** Admin-requested second opinion from Claude. */
    public function aiCheck(Request $request, Review $review): array
    {
        $rules = $this->risk($review);
        $review->loadMissing('vendor:id,business_name');

        if (! $this->ai->enabled() || ! $this->ai->consumeQuota($request, 'user')) {
            return ['ai' => false, 'rules' => $rules, 'assessment' => null];
        }

        $others = Review::query()->where('vendor_id', $review->vendor_id)->whereKeyNot($review->id)
            ->latest()->limit(15)->get(['rating', 'comment', 'created_at'])
            ->map(fn ($other) => ['rating' => $other->rating, 'comment' => Str::limit((string) $other->comment, 300), 'date' => $other->created_at?->toDateString()]);

        $system = <<<'PROMPT'
        You help a marketplace moderator in Egypt judge whether a vendor review is likely fake or manipulated
        (written by the vendor, a competitor, paid, or copy-pasted). Reviews may be in Arabic, Egyptian dialect or English.
        Weigh the rule signals given, the text itself (specific details of a real wedding vs generic praise/attack, marketing tone,
        mentions of competitors), and how it compares with the vendor's other reviews.
        Return a risk from 0 to 100 and up to 4 short reasons in English. Be calibrated: most reviews are genuine.
        Never recommend deleting; the moderator decides.
        PROMPT;

        $assessment = $this->ai->json('review_check', $system, [[
            'role' => 'user',
            'content' => json_encode([
                'review' => [
                    'rating' => $review->rating, 'title' => $review->title,
                    'comment' => Str::limit((string) $review->comment, 1500),
                    'has_booking' => (bool) $review->booking_id, 'date' => $review->created_at?->toDateString(),
                ],
                'rule_signals' => $rules,
                'other_reviews_for_vendor' => $others,
            ], JSON_UNESCAPED_UNICODE),
        ]], [
            'type' => 'object',
            'properties' => [
                'risk' => ['type' => 'integer'],
                'verdict' => ['type' => 'string', 'enum' => ['likely_genuine', 'unclear', 'likely_fake']],
                'reasons' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['risk', 'verdict', 'reasons'],
            'additionalProperties' => false,
        ], maxTokens: 2000, effort: 'medium', context: ['user_id' => $request->user()?->id, 'vendor_id' => $review->vendor_id]);

        if ($assessment) {
            $assessment['risk'] = max(0, min(100, (int) $assessment['risk']));
            $assessment['reasons'] = array_slice($assessment['reasons'], 0, 4);
        }

        return ['ai' => (bool) $assessment, 'rules' => $rules, 'assessment' => $assessment];
    }

    private function normalise(string $text): string
    {
        return mb_strtolower(preg_replace('/[\s\p{P}]+/u', ' ', $text));
    }
}
