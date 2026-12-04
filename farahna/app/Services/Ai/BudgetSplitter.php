<?php

namespace App\Services\Ai;

use App\Models\Vendor;

/**
 * Rule-based EGP budget split for a Mansoura wedding (feature #2). Instant and
 * free; the planner (#1) builds on it so Claude never has to do the maths.
 */
class BudgetSplitter
{
    /** Default shares for a typical Mansoura wedding, in percent. */
    public const DEFAULT_SHARES = [
        'hall' => 45,
        'photography' => 14,
        'makeup' => 8,
        'dress' => 13,
        'other' => 20,
    ];

    /** How the "other" share is usually spent. */
    public const OTHER_SPLIT = [
        'zaffa_dj' => 35,
        'henna_night' => 20,
        'katb_el_ketab' => 15,
        'cake_sweets' => 15,
        'invitations_favours' => 15,
    ];

    public const LABELS = [
        'hall' => ['Wedding hall', 'قاعة الفرح'],
        'photography' => ['Photography & video', 'تصوير وفيديو'],
        'makeup' => ['Makeup & hair', 'مكياج وشعر'],
        'dress' => ['Wedding dress', 'فستان الفرح'],
        'other' => ['Zaffa, henna, katb el-ketab & extras', 'الزفة والحنة وكتب الكتاب والباقي'],
        'zaffa_dj' => ['Zaffa & DJ', 'الزفة والدي جي'],
        'henna_night' => ['Henna night', 'ليلة الحنة'],
        'katb_el_ketab' => ['Katb el-ketab', 'كتب الكتاب'],
        'cake_sweets' => ['Cake & sweets', 'التورتة والحلويات'],
        'invitations_favours' => ['Invitations & favours', 'الدعوات والهدايا'],
    ];

    /** Vendor categories that exist on Farahna (others are "extras"). */
    public const MARKETPLACE = ['hall', 'photography', 'makeup', 'dress'];

    /**
     * @param  array<int, string>|null  $categories  marketplace categories the couple still needs (null = all)
     * @return array{total: int, guests: int|null, breakdown: array<int, array<string, mixed>>, extras: array<int, array<string, mixed>>, warnings: array<int, array{en: string, ar: string}>}
     */
    public function split(int $budget, ?int $guests = null, ?array $categories = null, ?int $areaId = null): array
    {
        $needed = $categories === null
            ? self::MARKETPLACE
            : array_values(array_intersect(self::MARKETPLACE, $categories));

        $shares = array_intersect_key(self::DEFAULT_SHARES, array_flip([...$needed, 'other']));

        // Bigger weddings spend more on the hall (per-head catering/seating).
        if (isset($shares['hall']) && $guests) {
            $shift = $guests >= 400 ? 8 : ($guests >= 250 ? 4 : ($guests <= 100 ? -6 : 0));
            $shares['hall'] += $shift;
            $shares['other'] -= $shift;
        }

        $sum = array_sum($shares) ?: 1;
        $breakdown = [];
        $allocated = 0;
        $keys = array_keys($shares);

        foreach ($keys as $index => $key) {
            $pct = $shares[$key] * 100 / $sum;
            // Round to the nearest 500 EGP; the last line absorbs the remainder
            // so the parts always add up to the budget exactly.
            $amount = $index === count($keys) - 1
                ? $budget - $allocated
                : (int) (round($budget * $pct / 100 / 500) * 500);
            $allocated += $amount;

            $line = [
                'category' => $key,
                'label_en' => self::LABELS[$key][0],
                'label_ar' => self::LABELS[$key][1],
                'pct' => round($amount * 100 / max($budget, 1), 1),
                'amount' => $amount,
            ];

            if (in_array($key, self::MARKETPLACE, true)) {
                $line['vendors_in_range'] = $this->vendorsInRange($key, $amount, $guests, $areaId);
            }

            $breakdown[] = $line;
        }

        $otherAmount = collect($breakdown)->firstWhere('category', 'other')['amount'] ?? 0;
        $extras = [];
        foreach (self::OTHER_SPLIT as $key => $pct) {
            $extras[] = [
                'category' => $key,
                'label_en' => self::LABELS[$key][0],
                'label_ar' => self::LABELS[$key][1],
                'amount' => (int) (round($otherAmount * $pct / 100 / 100) * 100),
            ];
        }

        return [
            'total' => $budget,
            'guests' => $guests,
            'breakdown' => $breakdown,
            'extras' => $extras,
            'warnings' => $this->warnings($breakdown, $guests),
        ];
    }

    public function vendorsInRange(string $category, int $amount, ?int $guests, ?int $areaId): int
    {
        return $this->inRangeQuery($category, $amount, $guests, $areaId)->count();
    }

    public function inRangeQuery(string $category, int $amount, ?int $guests, ?int $areaId)
    {
        return Vendor::query()
            ->publiclyVisible()
            ->whereHas('category', fn ($query) => $query->where('slug', $category))
            ->where(fn ($query) => $query->whereNull('min_price')->orWhere('min_price', '<=', $amount))
            ->when($areaId, fn ($query) => $query->where('area_id', $areaId))
            ->when($category === 'hall' && $guests, fn ($query) => $query->whereHas('venue', fn ($venue) => $venue->where('seated_capacity', '>=', $guests)));
    }

    private function warnings(array $breakdown, ?int $guests): array
    {
        $warnings = [];
        foreach ($breakdown as $line) {
            if (($line['vendors_in_range'] ?? null) === 0) {
                $warnings[] = [
                    'en' => "No {$line['label_en']} on Farahna fits EGP ".number_format($line['amount']).' yet. Consider moving budget from another line.',
                    'ar' => "مفيش {$line['label_ar']} على فرحنا في حدود ".number_format($line['amount']).' جنيه لسه. ممكن تنقلي جزء من بند تاني.',
                ];
            }
        }

        $hall = collect($breakdown)->firstWhere('category', 'hall');
        if ($hall && $guests && $hall['amount'] / $guests < 150) {
            $warnings[] = [
                'en' => 'The hall allowance is under EGP 150 per guest, which is tight in Mansoura.',
                'ar' => 'ميزانية القاعة أقل من 150 جنيه للفرد، ودي ضيقة شوية في المنصورة.',
            ];
        }

        return $warnings;
    }
}
