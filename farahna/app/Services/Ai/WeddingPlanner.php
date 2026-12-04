<?php

namespace App\Services\Ai;

use App\Http\Resources\VendorResource;
use App\Models\Area;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * AI wedding planner chat (feature #1).
 *
 * Claude talks to the couple and keeps the brief (budget, guests, date,
 * district, categories) up to date. The shortlist and the cost breakdown are
 * always computed here from real Farahna data, so Claude never invents vendors
 * or prices. Without a key a scripted assistant asks for the same brief.
 */
class WeddingPlanner
{
    public function __construct(
        private readonly AiClient $ai,
        private readonly BudgetSplitter $splitter,
    ) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $brief
     */
    public function turn(Request $request, array $messages, array $brief, string $locale): array
    {
        $brief = $this->normaliseBrief($brief);
        $messages = $this->cleanMessages($messages);
        $areas = Area::query()->where('is_active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_ar']);

        $ai = null;
        if ($messages !== [] && $this->ai->enabled() && $this->ai->consumeQuota($request, $request->user() ? 'user' : 'guest')) {
            $ai = $this->askClaude($messages, $brief, $areas, $locale, $request->user()?->id);
        }

        if ($ai) {
            $brief = $this->normaliseBrief(array_merge($brief, array_filter($ai['brief'] ?? [], fn ($value) => $value !== null && $value !== [])));
            $reply = trim((string) ($ai['reply'] ?? ''));
        } else {
            $last = collect($messages)->last(fn ($message) => $message['role'] === 'user');
            $brief = $this->normaliseBrief(array_merge($brief, array_filter($this->parse((string) ($last['content'] ?? ''), $areas), fn ($value) => $value !== null)));
            $reply = $this->scriptedReply($brief, $areas, $locale);
        }

        return [
            'ai' => (bool) $ai,
            'reply' => $reply,
            'brief' => $brief,
            'missing' => $this->missing($brief),
            ...$this->plan($brief),
        ];
    }

    /** Budget split + real vendor shortlist for a brief. */
    public function plan(array $brief): array
    {
        if (! $brief['budget']) {
            return ['breakdown' => [], 'extras' => [], 'warnings' => [], 'shortlist' => []];
        }

        $split = $this->splitter->split($brief['budget'], $brief['guests'], $brief['categories'], $brief['area_id']);
        $shortlist = [];

        foreach ($split['breakdown'] as $line) {
            if (! in_array($line['category'], BudgetSplitter::MARKETPLACE, true)) {
                continue;
            }

            $base = $this->splitter->inRangeQuery($line['category'], $line['amount'], $brief['guests'], $brief['area_id']);
            $vendors = (clone $base)->with(['category', 'area.city.governorate', 'approvedCoverMedia', 'approvedFallbackMedia', 'venue'])
                ->orderByDesc('is_featured')->orderByDesc('avg_rating')->orderBy('min_price')
                ->limit(3)->get();
            $overBudget = false;

            // Nothing in range: show the closest options and say so.
            if ($vendors->isEmpty()) {
                $overBudget = true;
                $vendors = Vendor::query()->publiclyVisible()
                    ->whereHas('category', fn ($query) => $query->where('slug', $line['category']))
                    ->when($brief['area_id'], fn ($query, $area) => $query->where('area_id', $area))
                    ->with(['category', 'area.city.governorate', 'approvedCoverMedia', 'approvedFallbackMedia', 'venue'])
                    ->orderBy('min_price')->limit(2)->get();
            }

            $shortlist[] = [
                'category' => $line['category'],
                'label_en' => $line['label_en'],
                'label_ar' => $line['label_ar'],
                'allowance' => $line['amount'],
                'over_budget' => $overBudget,
                'vendors' => VendorResource::collection($vendors)->resolve(),
            ];
        }

        return [
            'breakdown' => $split['breakdown'],
            'extras' => $split['extras'],
            'warnings' => $split['warnings'],
            'shortlist' => $shortlist,
        ];
    }

    private function askClaude(array $messages, array $brief, $areas, string $locale, ?int $userId): ?array
    {
        $districts = $areas->map(fn ($area) => "{$area->id}: {$area->name_ar} ({$area->name_en})")->implode("\n");
        $system = <<<PROMPT
        You are "فرحنا" (Farahna), a warm wedding planner for couples in Mansoura, Egypt.
        Speak Egyptian Arabic (عامية مصرية) by default; reply in English only if the user writes in English.
        Keep replies short: 2-5 sentences, friendly, practical, no lists longer than 4 items, no emojis overload (one at most).

        Your job each turn:
        1. Update the brief from what the couple said: total budget in EGP (integer), guest count, wedding date (YYYY-MM-DD),
           district (area_id from the list below) and which vendor categories they still need
           (any of: hall, photography, makeup, dress). Keep values you already know unless they change them.
           Interpret Egyptian amounts: "300 ألف" = 300000, "نص مليون" = 500000, "مليون" = 1000000.
        2. If something important is missing, ask for ONE missing item, in this order: budget, guests, date, district.
        3. When the brief is complete, give 1-2 useful tips (for example saving on the hall by choosing a weekday,
           or booking the photographer early in wedding season) and tell them the shortlist and budget split are shown next to the chat.

        Rules:
        - Never invent vendor names, prices or availability. Only mention vendors from the shortlist in the context,
          and only if the brief did not change this turn; if it changed, say the shortlist was updated.
        - Never ask for phone numbers or personal data. Bookings and payments happen on Farahna, not in chat.
        - Stay on wedding planning. Politely decline anything else.
        - Today's date and the current brief are in the <context> block of the latest message.

        Mansoura districts on Farahna (area_id: name):
        {$districts}
        PROMPT;

        $plan = $this->plan($brief);
        $context = [
            'today' => now()->toDateString(),
            'ui_language' => $locale,
            'brief' => $brief,
            'budget_split' => collect($plan['breakdown'])->map(fn ($line) => [$line['category'] => $line['amount']])->collapse(),
            'shortlist' => collect($plan['shortlist'])->map(fn ($group) => [
                'category' => $group['category'],
                'vendors' => collect($group['vendors'])->map(fn ($vendor) => [
                    'name' => $vendor['business_name'],
                    'district' => $vendor['area_ar'],
                    'price_from' => $vendor['price_from'],
                    'rating' => $vendor['reviews_count'] >= 5 ? $vendor['rating'] : null,
                ])->all(),
            ])->all(),
        ];

        $last = array_key_last($messages);
        $messages[$last]['content'] = '<context>'.json_encode($context, JSON_UNESCAPED_UNICODE)."</context>\n\n".$messages[$last]['content'];

        $nullableInt = ['type' => ['integer', 'null']];

        return $this->ai->json('planner', $system, $messages, [
            'type' => 'object',
            'properties' => [
                'reply' => ['type' => 'string'],
                'brief' => [
                    'type' => 'object',
                    'properties' => [
                        'budget' => $nullableInt,
                        'guests' => $nullableInt,
                        'wedding_date' => ['type' => ['string', 'null']],
                        'area_id' => $nullableInt,
                        'categories' => [
                            'type' => ['array', 'null'],
                            'items' => ['type' => 'string', 'enum' => BudgetSplitter::MARKETPLACE],
                        ],
                    ],
                    'required' => ['budget', 'guests', 'wedding_date', 'area_id', 'categories'],
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['reply', 'brief'],
            'additionalProperties' => false,
        ], maxTokens: 3000, effort: 'low', context: ['user_id' => $userId]);
    }

    public function normaliseBrief(array $brief): array
    {
        $int = fn ($value, $min, $max) => is_numeric($value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
        $date = $brief['wedding_date'] ?? null;
        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) >= strtotime('today') ? $date : null;
        $categories = $brief['categories'] ?? null;
        $categories = is_array($categories) ? array_values(array_intersect(BudgetSplitter::MARKETPLACE, $categories)) : null;
        $areaId = $int($brief['area_id'] ?? null, 1, PHP_INT_MAX);
        if ($areaId && ! Area::whereKey($areaId)->where('is_active', true)->exists()) {
            $areaId = null;
        }

        return [
            'budget' => $int($brief['budget'] ?? null, 10_000, 50_000_000),
            'guests' => $int($brief['guests'] ?? null, 10, 5000),
            'wedding_date' => $date,
            'area_id' => $areaId,
            'categories' => $categories ?: null,
        ];
    }

    private function cleanMessages(array $messages): array
    {
        $clean = [];
        foreach (array_slice($messages, -16) as $message) {
            $role = ($message['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = Str::limit(trim(strip_tags((string) ($message['content'] ?? ''))), 1500, '');
            if ($content === '') {
                continue;
            }
            // Merge consecutive turns from the same side; the API needs a user turn first and last.
            if ($clean !== [] && $clean[array_key_last($clean)]['role'] === $role) {
                $clean[array_key_last($clean)]['content'] .= "\n".$content;
            } else {
                $clean[] = ['role' => $role, 'content' => $content];
            }
        }
        while ($clean !== [] && $clean[0]['role'] !== 'user') {
            array_shift($clean);
        }
        while ($clean !== [] && $clean[array_key_last($clean)]['role'] !== 'user') {
            array_pop($clean);
        }

        return $clean;
    }

    private function missing(array $brief): array
    {
        return array_values(array_filter(['budget', 'guests', 'wedding_date', 'area_id'], fn ($key) => $brief[$key] === null));
    }

    /** Light parser for the scripted (no-AI) assistant. */
    public function parse(string $text, $areas): array
    {
        $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٬' => '', ',' => '']);
        $result = ['budget' => null, 'guests' => null, 'wedding_date' => null, 'area_id' => null];

        if (preg_match('/(\d{4}-\d{2}-\d{2})/', $text, $match)) {
            $result['wedding_date'] = $match[1];
            $text = str_replace($match[1], ' ', $text);
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*(مليون|million|m\b)/iu', $text, $match)) {
            $result['budget'] = (int) round((float) $match[1] * 1_000_000);
            $text = str_replace($match[0], ' ', $text);
        } elseif (preg_match('/(\d+(?:\.\d+)?)\s*(ألف|الف|آلاف|k\b|thousand)/iu', $text, $match)) {
            $result['budget'] = (int) round((float) $match[1] * 1000);
            $text = str_replace($match[0], ' ', $text);
        } elseif (preg_match('/نص\s*مليون|half\s*a?\s*million/iu', $text)) {
            $result['budget'] = 500_000;
        }
        if (preg_match('/(\d{2,4})\s*(فرد|شخص|ضيف|معزوم|guest|people|person)/iu', $text, $match)) {
            $result['guests'] = (int) $match[1];
            $text = str_replace($match[0], ' ', $text);
        }
        // Bare numbers: a big one is a budget, a small one is a guest count.
        foreach (preg_match_all('/\b\d+\b/', $text, $numbers) ? $numbers[0] : [] as $number) {
            $number = (int) $number;
            if ($number >= 10_000 && ! $result['budget']) {
                $result['budget'] = $number;
            } elseif ($number >= 20 && $number <= 3000 && ! $result['guests']) {
                $result['guests'] = $number;
            }
        }
        foreach ($areas as $area) {
            if (mb_stripos($text, $area->name_ar) !== false || stripos($text, $area->name_en) !== false) {
                $result['area_id'] = $area->id;
            }
        }

        return $result;
    }

    private function scriptedReply(array $brief, $areas, string $locale): string
    {
        $ar = $locale !== 'en';
        $missing = $this->missing($brief);
        $districts = $areas->pluck($ar ? 'name_ar' : 'name_en')->implode($ar ? '، ' : ', ');

        return match ($missing[0] ?? null) {
            'budget' => $ar ? 'أهلاً بيكي في فرحنا! قوليلي ميزانية الفرح كلها تقريباً كام؟ (مثلاً 300 ألف جنيه)' : 'Welcome to Farahna! Roughly what is your total wedding budget? (e.g. EGP 300,000)',
            'guests' => $ar ? 'تمام! المعازيم هيبقوا حوالي كام فرد؟' : 'Great! About how many guests are you expecting?',
            'wedding_date' => $ar ? 'حلو جداً. حددتوا ميعاد الفرح؟ اكتبيه كده: 2027-05-20 (أو اختاريه من فوق).' : 'Lovely. Do you have a wedding date? Write it like 2027-05-20 (or pick it above).',
            'area_id' => $ar ? "وأخيراً، تحبي القاعة تكون في أنهي منطقة؟ ({$districts})" : "Last one: which district do you prefer? ({$districts})",
            default => $ar
                ? 'كده الصورة كاملة! قسمت لك الميزانية واخترت لك موردين في حدودها جنب الشات. تقدري تستفسري من أي حد فيهم مباشرة.'
                : 'All set! I split your budget and picked vendors that fit it next to the chat. You can send an inquiry to any of them directly.',
        };
    }
}
