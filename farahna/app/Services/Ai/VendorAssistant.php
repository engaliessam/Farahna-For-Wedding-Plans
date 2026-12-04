<?php

namespace App\Services\Ai;

use App\Models\Event;
use App\Models\Inquiry;
use App\Models\Vendor;
use App\Services\VendorCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Vendor-side AI tools: inquiry reply drafts (#4), listing writer (#5) and
 * demand/pricing insights (#7). Each has a rule-based fallback.
 */
class VendorAssistant
{
    private const EVENT_AR = ['wedding' => 'الفرح', 'engagement' => 'الخطوبة', 'henna' => 'ليلة الحنة', 'katb_ktab' => 'كتب الكتاب', 'other' => 'المناسبة'];

    private const SLOT_AR = ['daytime' => 'الفترة الصباحية', 'evening' => 'الفترة المسائية', 'full_day' => 'اليوم كامل', 'flexible' => 'أي فترة'];

    public function __construct(
        private readonly AiClient $ai,
        private readonly VendorCalendar $calendar,
    ) {}

    // ---------------------------------------------------------------- #4

    public function draftInquiryReply(Request $request, Vendor $vendor, Inquiry $inquiry, string $tone, string $language): array
    {
        $vendor->loadMissing(['category', 'area', 'venue', 'packages' => fn ($query) => $query->where('is_active', true)->orderBy('price')]);
        $inquiry->loadMissing(['user:id,name', 'package:id,name,price']);

        $availability = 'unknown';
        if ($inquiry->event_date) {
            $date = $inquiry->event_date instanceof \DateTimeInterface ? $inquiry->event_date->format('Y-m-d') : (string) $inquiry->event_date;
            if ($this->calendar->hasPublishedSchedule($vendor->id, $date)) {
                $availability = $this->calendar->selectedTimeIsBookable($vendor->id, $date, $inquiry->time_slot === 'flexible' ? 'daytime' : $inquiry->time_slot)
                    || ($inquiry->time_slot === 'flexible' && $this->calendar->selectedTimeIsBookable($vendor->id, $date, 'evening'))
                    ? 'available' : 'booked';
            }
        }

        $facts = [
            'vendor' => [
                'name' => $vendor->business_name,
                'category' => $vendor->category?->slug,
                'district' => $vendor->area?->name_ar,
                'price_from' => $vendor->min_price,
                'price_to' => $vendor->max_price,
                'seated_capacity' => $vendor->venue?->seated_capacity,
                'packages' => $vendor->packages->take(6)->map(fn ($package) => [
                    'name' => $package->name, 'price' => $package->price, 'guests_included' => $package->capacity_included,
                    'inclusions' => is_array($package->inclusions) ? array_slice($package->inclusions, 0, 6) : null,
                ])->all(),
            ],
            'inquiry' => [
                'customer_first_name' => Str::before((string) $inquiry->user?->name, ' ') ?: null,
                'event_type' => $inquiry->event_type,
                'event_date' => $inquiry->event_date ? (string) ($inquiry->event_date instanceof \DateTimeInterface ? $inquiry->event_date->format('Y-m-d') : $inquiry->event_date) : null,
                'time_slot' => $inquiry->time_slot,
                'guests' => $inquiry->guest_count,
                'budget_min' => $inquiry->budget_min,
                'budget_max' => $inquiry->budget_max,
                'package_asked' => $inquiry->package?->name,
                'customer_message' => Str::limit((string) $inquiry->message, 1200),
            ],
            'calendar_availability_on_date' => $availability,
        ];

        $draft = null;
        if ($this->ai->enabled() && $this->ai->consumeQuota($request, 'vendor')) {
            $system = <<<'PROMPT'
            You draft replies for wedding vendors in Mansoura, Egypt, answering a couple's inquiry on Farahna.
            The vendor will read and edit your draft before sending it on WhatsApp or as quote notes. Write it as the vendor (first person plural is fine).

            - Language: Egyptian Arabic (عامية مهذبة) when language is "ar", natural English when "en".
            - Tone: "formal" = respectful and polished; "friendly" = warm and light, still professional.
            - 60-140 words. Greet the customer by first name if given. Congratulate them.
            - Answer what they asked using ONLY the facts provided: availability, the best-matching package and its price,
              capacity vs their guest count, and how their budget compares. Never invent prices, discounts, inclusions or dates.
            - If availability is "unknown", offer to confirm the date. If "booked", say so kindly and suggest asking about nearby dates.
            - End with one clear next step (visit, call, or accepting a quote on Farahna). No phone numbers, no links, no placeholders like [name].
            PROMPT;

            $result = $this->ai->json('inquiry_reply', $system, [[
                'role' => 'user',
                'content' => json_encode(['language' => $language, 'tone' => $tone, 'facts' => $facts], JSON_UNESCAPED_UNICODE),
            ]], [
                'type' => 'object',
                'properties' => ['draft' => ['type' => 'string']],
                'required' => ['draft'],
                'additionalProperties' => false,
            ], maxTokens: 2000, effort: 'low', context: ['user_id' => $request->user()?->id, 'vendor_id' => $vendor->id]);

            $draft = trim((string) ($result['draft'] ?? '')) ?: null;
        }

        return [
            'ai' => $draft !== null,
            'draft' => $draft ?? $this->templateReply($facts, $language),
            'availability' => $availability,
        ];
    }

    private function templateReply(array $facts, string $language): string
    {
        $i = $facts['inquiry'];
        $v = $facts['vendor'];
        $package = collect($v['packages'])->first(fn ($package) => $i['budget_max'] === null || (float) $package['price'] <= (float) $i['budget_max']) ?? ($v['packages'][0] ?? null);
        $name = $i['customer_first_name'];

        if ($language === 'en') {
            $lines = [($name ? "Hello {$name}," : 'Hello,').' congratulations and thank you for contacting '.$v['name'].'!'];
            $lines[] = match ($facts['calendar_availability_on_date']) {
                'available' => "Good news: {$i['event_date']} is currently available.",
                'booked' => "Unfortunately {$i['event_date']} is already booked. We would be happy to check nearby dates for you.",
                default => $i['event_date'] ? "We will confirm availability for {$i['event_date']} right away." : 'Please tell us your preferred date so we can check availability.',
            };
            if ($package) {
                $lines[] = "Our {$package['name']} package is EGP ".number_format((float) $package['price']).'.';
            }
            $lines[] = 'We would love to welcome you for a visit, or we can send you a quote on Farahna.';

            return implode(' ', $lines);
        }

        $event = self::EVENT_AR[$i['event_type']] ?? 'المناسبة';
        $lines = [($name ? "أهلاً يا {$name}،" : 'أهلاً بيكم،')." ألف مبروك وشكراً لتواصلكم مع {$v['name']}!"];
        $lines[] = match ($facts['calendar_availability_on_date']) {
            'available' => "يسعدنا نبلغكم إن يوم {$i['event_date']} متاح حالياً لـ{$event}".($i['time_slot'] ? ' ('.(self::SLOT_AR[$i['time_slot']] ?? '').')' : '').'.',
            'booked' => "للأسف يوم {$i['event_date']} محجوز، ويسعدنا نشوف معاكم أقرب ميعاد متاح.",
            default => $i['event_date'] ? "هنأكد لكم حالاً إذا كان يوم {$i['event_date']} متاح." : 'ياريت تبلغونا بالميعاد المناسب ليكم عشان نأكد التوافر.',
        };
        if ($package) {
            $lines[] = "باقة {$package['name']} سعرها ".number_format((float) $package['price']).' جنيه'.($i['guests'] && $package['guests_included'] ? ' وبتشمل '.$package['guests_included'].' فرد' : '').'.';
        }
        $lines[] = 'نتشرف بزيارتكم، أو نبعت لكم عرض سعر على فرحنا تقدروا توافقوا عليه بسهولة.';

        return implode("\n", $lines);
    }

    // ---------------------------------------------------------------- #5

    public function writeListing(Request $request, Vendor $vendor, string $highlights, string $tone): array
    {
        $vendor->loadMissing(['category', 'area', 'venue', 'packages' => fn ($query) => $query->where('is_active', true)->orderBy('price')]);

        $facts = [
            'name' => $vendor->business_name,
            'category' => $vendor->category?->name_en,
            'district_ar' => $vendor->area?->name_ar,
            'district_en' => $vendor->area?->name_en,
            'city' => 'Mansoura',
            'price_from' => $vendor->min_price,
            'price_to' => $vendor->max_price,
            'experience_years' => $vendor->experience_years,
            'seated_capacity' => $vendor->venue?->seated_capacity,
            'packages' => $vendor->packages->take(5)->pluck('name')->all(),
            'current_tagline' => $vendor->tagline,
            'current_description' => Str::limit((string) $vendor->description, 800),
            'owner_highlights' => Str::limit($highlights, 800),
        ];

        if ($this->ai->enabled() && $this->ai->consumeQuota($request, 'vendor')) {
            $system = <<<'PROMPT'
            You write marketplace listings for wedding vendors in Mansoura, Egypt (Farahna).
            Produce a tagline and a description in Arabic (modern, warm Egyptian-friendly Arabic that brides understand) and in English.
            - Tagline: max 80 characters, no quotes, no emojis.
            - Description: 70-130 words, 2 short paragraphs, concrete (what you offer, who it suits, where you are), no superlatives you cannot prove
              ("best in Egypt"), no prices unless given, no phone numbers, no links, no hashtags.
            - Use only the facts and the owner's highlights provided. Tone: "elegant" = refined; "friendly" = warm and simple.
            PROMPT;

            $result = $this->ai->json('listing_writer', $system, [[
                'role' => 'user',
                'content' => json_encode(['tone' => $tone, 'facts' => $facts], JSON_UNESCAPED_UNICODE),
            ]], [
                'type' => 'object',
                'properties' => [
                    'tagline_ar' => ['type' => 'string'], 'tagline_en' => ['type' => 'string'],
                    'description_ar' => ['type' => 'string'], 'description_en' => ['type' => 'string'],
                ],
                'required' => ['tagline_ar', 'tagline_en', 'description_ar', 'description_en'],
                'additionalProperties' => false,
            ], maxTokens: 3000, effort: 'low', context: ['user_id' => $request->user()?->id, 'vendor_id' => $vendor->id]);

            if ($result) {
                return ['ai' => true] + array_map(fn ($text) => trim((string) $text), $result);
            }
        }

        // Fallback: a structured template the vendor can edit.
        $category = $vendor->category?->slug;
        $whatAr = ['hall' => 'قاعة أفراح', 'photography' => 'تصوير أفراح', 'makeup' => 'مكياج عرايس', 'dress' => 'فساتين زفاف'][$category] ?? 'خدمات أفراح';
        $whatEn = ['hall' => 'wedding venue', 'photography' => 'wedding photography', 'makeup' => 'bridal makeup', 'dress' => 'wedding dresses'][$category] ?? 'wedding services';
        $area = $vendor->area;

        return [
            'ai' => false,
            'tagline_ar' => "{$whatAr} في {$area?->name_ar}، المنصورة",
            'tagline_en' => ucfirst($whatEn)." in {$area?->name_en}, Mansoura",
            'description_ar' => "{$vendor->business_name} بيقدم {$whatAr} في {$area?->name_ar} بالمنصورة".($vendor->experience_years ? " بخبرة {$vendor->experience_years} سنين" : '').'.'
                .($highlights ? "\n".trim($highlights) : '')."\nتواصلوا معانا على فرحنا لمعرفة المواعيد المتاحة والباقات.",
            'description_en' => "{$vendor->business_name} offers {$whatEn} in {$area?->name_en}, Mansoura".($vendor->experience_years ? " with {$vendor->experience_years} years of experience" : '').'.'
                .($highlights ? "\n".trim($highlights) : '')."\nSend us an inquiry on Farahna to check dates and packages.",
        ];
    }

    // ---------------------------------------------------------------- #7

    public function insights(Request $request, Vendor $vendor): array
    {
        $vendor->loadMissing(['category', 'area.city']);
        $since = now()->subWeeks(12)->startOfWeek();

        $weekly = function ($query, string $column = 'created_at') use ($since) {
            $rows = $query->where($column, '>=', $since)->pluck($column)
                ->groupBy(fn ($date) => \Illuminate\Support\Carbon::parse($date)->startOfWeek()->toDateString())
                ->map->count();
            $series = [];
            for ($week = $since->copy(); $week->lessThanOrEqualTo(now()); $week->addWeek()) {
                $series[] = ['week' => $week->toDateString(), 'count' => (int) ($rows[$week->toDateString()] ?? 0)];
            }

            return $series;
        };

        $views = $weekly(Event::query()->where('vendor_id', $vendor->id)->where('name', 'vendor_view'));
        $inquiries = $weekly($vendor->inquiries()->getQuery());

        $peakMonths = $vendor->inquiries()->whereNotNull('event_date')->pluck('event_date')
            ->groupBy(fn ($date) => (int) \Illuminate\Support\Carbon::parse($date)->month)->map->count()
            ->sortDesc()->take(3)->map(fn ($count, $month) => ['month' => $month, 'count' => $count])->values()->all();

        // Category-wide demand by month as a fallback signal when the vendor is new.
        $marketPeak = DB::table('inquiries')
            ->join('vendors', 'vendors.id', '=', 'inquiries.vendor_id')
            ->where('vendors.category_id', $vendor->category_id)->whereNotNull('inquiries.event_date')
            ->pluck('inquiries.event_date')
            ->groupBy(fn ($date) => (int) \Illuminate\Support\Carbon::parse($date)->month)->map->count()
            ->sortDesc()->take(3)->map(fn ($count, $month) => ['month' => $month, 'count' => $count])->values()->all();

        $peers = Vendor::query()->publiclyVisible()->where('category_id', $vendor->category_id)
            ->whereHas('area', fn ($area) => $area->where('city_id', $vendor->area?->city_id))
            ->whereNotNull('min_price')->pluck('min_price')->map(fn ($price) => (float) $price)->sort()->values();
        $myPrice = $vendor->min_price !== null ? (float) $vendor->min_price : null;
        $pricePosition = [
            'my_price_from' => $myPrice,
            'peer_count' => $peers->count(),
            'peer_median' => $peers->count() ? (float) $peers->median() : null,
            'peer_min' => $peers->first(),
            'peer_max' => $peers->last(),
            'percentile' => ($myPrice !== null && $peers->count() > 1)
                ? (int) round($peers->filter(fn ($price) => $price < $myPrice)->count() * 100 / ($peers->count() - 1))
                : null,
        ];

        $inq90 = $vendor->inquiries()->where('created_at', '>=', now()->subDays(90))->count();
        $won90 = $vendor->inquiries()->where('created_at', '>=', now()->subDays(90))->whereIn('status', ['accepted', 'converted'])->count();
        $views90 = Event::query()->where('vendor_id', $vendor->id)->where('name', 'vendor_view')->where('created_at', '>=', now()->subDays(90))->count();
        $responded = $vendor->inquiries()->where('created_at', '>=', now()->subDays(90))->where('status', '!=', 'new')->count();

        $metrics = [
            'views_90d' => $views90,
            'inquiries_90d' => $inq90,
            'view_to_inquiry_pct' => $views90 ? round($inq90 * 100 / $views90, 1) : null,
            'win_rate_pct' => $inq90 ? round($won90 * 100 / $inq90, 1) : null,
            'response_rate_pct' => $inq90 ? round($responded * 100 / $inq90, 1) : null,
            'profile_completeness' => $vendor->profile_completeness,
            'reviews_count' => $vendor->reviews_count,
            'photos' => $vendor->media()->where('moderation_status', 'approved')->count(),
        ];

        $base = [
            'period' => ['from' => $since->toDateString(), 'to' => now()->toDateString()],
            'views' => $views,
            'inquiries' => $inquiries,
            'peak_months' => $peakMonths,
            'market_peak_months' => $marketPeak,
            'price_position' => $pricePosition,
            'metrics' => $metrics,
        ];

        $cacheKey = 'ai-insights:'.$vendor->id.':'.md5(json_encode([$pricePosition, $metrics, $peakMonths]));
        $tips = Cache::get($cacheKey);
        $ai = false;

        if ($tips === null && $this->ai->enabled() && $this->ai->consumeQuota($request, 'vendor')) {
            $system = <<<'PROMPT'
            You are a growth advisor for wedding vendors on Farahna, a marketplace in Mansoura, Egypt.
            Given the vendor's numbers, give exactly 3 concrete, prioritised tips to get more inquiries and bookings.
            Each tip: one sentence in Egyptian Arabic and the same sentence in English. Base every tip on the numbers given
            (mention the number). No generic advice, no promises, no invented market data. If data is thin, say what to do to collect it.
            PROMPT;

            $result = $this->ai->json('vendor_insights', $system, [[
                'role' => 'user',
                'content' => json_encode(['category' => $vendor->category?->slug] + $base + ['views' => null, 'inquiries' => null], JSON_UNESCAPED_UNICODE),
            ]], [
                'type' => 'object',
                'properties' => ['tips' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['ar' => ['type' => 'string'], 'en' => ['type' => 'string']],
                    'required' => ['ar', 'en'],
                    'additionalProperties' => false,
                ]]],
                'required' => ['tips'],
                'additionalProperties' => false,
            ], maxTokens: 2000, effort: 'low', context: ['user_id' => $request->user()?->id, 'vendor_id' => $vendor->id]);

            if (! empty($result['tips'])) {
                $tips = array_slice($result['tips'], 0, 3);
                $ai = true;
                Cache::put($cacheKey, $tips, now()->addHours(6));
            }
        } elseif ($tips !== null) {
            $ai = true;
        }

        return $base + ['ai' => $ai, 'tips' => $tips ?? $this->ruleTips($metrics, $pricePosition)];
    }

    private function ruleTips(array $metrics, array $price): array
    {
        $tips = [];
        if (($price['percentile'] ?? null) !== null && $price['percentile'] >= 75) {
            $tips[] = ['ar' => "سعرك المبدئي أعلى من {$price['percentile']}% من المنافسين في المنصورة؛ أضف باقة أوفر أو وضّح المميزات اللي تبرر السعر.", 'en' => "Your starting price is above {$price['percentile']}% of peers in Mansoura; add an entry package or spell out what justifies it."];
        } elseif (($price['percentile'] ?? null) !== null && $price['percentile'] <= 20) {
            $tips[] = ['ar' => 'سعرك من الأرخص في فئتك؛ أبرز ده في الوصف واعرض باقة أعلى للي عايز خدمة أكتر.', 'en' => 'You are among the cheapest in your category; highlight it and add a premium package for upsell.'];
        }
        if (($metrics['photos'] ?? 0) < 8) {
            $tips[] = ['ar' => "عندك {$metrics['photos']} صور بس؛ الصفحات اللي فيها 8 صور أو أكتر بتجيب استفسارات أكتر.", 'en' => "You have only {$metrics['photos']} photos; listings with 8+ photos get more inquiries."];
        }
        if (($metrics['response_rate_pct'] ?? 100) < 80) {
            $tips[] = ['ar' => "رديت على {$metrics['response_rate_pct']}% بس من الاستفسارات؛ الرد في نفس اليوم بيرفع فرص الحجز.", 'en' => "You replied to only {$metrics['response_rate_pct']}% of inquiries; same-day replies win more bookings."];
        }
        if (($metrics['reviews_count'] ?? 0) < 5) {
            $tips[] = ['ar' => "عندك {$metrics['reviews_count']} تقييمات؛ اطلب من العرايس اللي اتعاملوا معاك يقيّموا بعد الفرح.", 'en' => "You have {$metrics['reviews_count']} reviews; ask past couples to review you after their wedding."];
        }
        if (($metrics['profile_completeness'] ?? 100) < 80) {
            $tips[] = ['ar' => "ملفك مكتمل {$metrics['profile_completeness']}%؛ كمّل الوصف والباقات عشان تظهر أعلى في البحث.", 'en' => "Your profile is {$metrics['profile_completeness']}% complete; finish the description and packages to rank higher."];
        }
        $tips[] = ['ar' => 'استخدم "اقترح رد" في الاستفسارات عشان ترد بسرعة وباحترافية.', 'en' => 'Use "Suggest reply" on inquiries to answer fast and professionally.'];

        return array_slice($tips, 0, 3);
    }
}
