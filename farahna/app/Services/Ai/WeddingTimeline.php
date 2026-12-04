<?php

namespace App\Services\Ai;

use Carbon\CarbonImmutable;

/**
 * Dated wedding checklist for Egyptian weddings (feature #8), including katb
 * el-ketab and the henna night. Rule-based: the customs are encoded once here.
 */
class WeddingTimeline
{
    /**
     * [key, anchor, days before anchor, category|null, English, Arabic]
     * anchor: wedding | katb | henna
     */
    private const TASKS = [
        ['budget', 'wedding', 365, null, 'Agree the total budget and guest list size with both families', 'اتفقوا على الميزانية وعدد المعازيم مع العيلتين'],
        ['book_hall', 'wedding', 300, 'hall', 'Visit and book the wedding hall', 'زوري القاعات واحجزي قاعة الفرح'],
        ['book_photographer', 'wedding', 240, 'photography', 'Book the photographer and videographer', 'احجزي المصور والفيديو'],
        ['dress_search', 'wedding', 210, 'dress', 'Start wedding dress shopping (buy or rent)', 'ابدئي تدوري على فستان الفرح (شراء أو إيجار)'],
        ['shabka', 'wedding', 180, null, 'Choose the shabka and gold', 'اختاروا الشبكة والدهب'],
        ['book_makeup', 'wedding', 150, 'makeup', 'Book the makeup artist and hairdresser', 'احجزي الميكب أرتيست والكوافير'],
        ['book_zaffa', 'wedding', 120, null, 'Book the zaffa troupe and DJ', 'احجزوا الزفة والدي جي'],
        ['invitations_design', 'wedding', 90, null, 'Design and print the invitations', 'صمموا واطبعوا الدعوات'],
        ['dress_fitting_1', 'wedding', 75, 'dress', 'First dress fitting', 'أول بروفة للفستان'],
        ['makeup_trial', 'wedding', 45, 'makeup', 'Makeup and hair trial', 'بروفة المكياج والشعر'],
        ['send_invitations', 'wedding', 40, null, 'Send the invitations', 'وزعوا الدعوات'],
        ['katb_medical', 'katb', 30, null, 'Pre-marriage medical check (required for the marriage contract)', 'كشف ما قبل الزواج (مطلوب لعقد الجواز)'],
        ['katb_mazoun', 'katb', 21, null, "Book the ma'zoun and agree the katb el-ketab venue", 'احجزوا المأذون واتفقوا على مكان كتب الكتاب'],
        ['katb_documents', 'katb', 21, null, 'Prepare national ID copies and personal photos for both', 'جهزوا صور البطاقات والصور الشخصية للعريس والعروسة'],
        ['henna_artist', 'henna', 21, null, 'Book the henna artist and plan the henna night', 'احجزي الحنانة ورتبي ليلة الحنة'],
        ['katb_witnesses', 'katb', 14, null, 'Confirm the two witnesses and the mahr details', 'أكدوا الشاهدين وتفاصيل المهر'],
        ['dress_final', 'wedding', 14, 'dress', 'Final dress fitting and pick-up date', 'آخر بروفة للفستان وميعاد الاستلام'],
        ['hall_headcount', 'wedding', 10, 'hall', 'Confirm the final headcount and menu with the hall', 'أكدي العدد النهائي والمنيو مع القاعة'],
        ['photo_shotlist', 'wedding', 7, 'photography', 'Send the shot list and timings to the photographer', 'ابعتي للمصور الصور المطلوبة والمواعيد'],
        ['final_payments', 'wedding', 5, null, 'Settle the remaining vendor payments', 'سددي باقي المبالغ للموردين'],
        ['henna_prep', 'henna', 2, null, 'Prepare henna night outfits, music and sweets', 'جهزي لبس ليلة الحنة والأغاني والحلويات'],
        ['katb_day', 'katb', 0, null, 'Katb el-ketab day', 'يوم كتب الكتاب'],
        ['henna_day', 'henna', 0, null, 'Henna night', 'ليلة الحنة'],
        ['bridal_bag', 'wedding', 1, null, 'Pack the bridal emergency bag', 'جهزي شنطة الطوارئ للعروسة'],
        ['wedding_day', 'wedding', 0, null, 'Wedding day: makeup, photos, zaffa and celebration', 'يوم الفرح: المكياج والتصوير والزفة'],
    ];

    /**
     * @return array{wedding_date: string, katb_date: string, henna_date: string, tasks: array<int, array<string, mixed>>}
     */
    public function build(string $weddingDate, ?string $katbDate = null, ?string $hennaDate = null): array
    {
        $today = CarbonImmutable::today();
        $wedding = CarbonImmutable::parse($weddingDate)->startOfDay();
        $anchors = [
            'wedding' => $wedding,
            'katb' => $katbDate ? CarbonImmutable::parse($katbDate)->startOfDay() : $wedding,
            'henna' => $hennaDate ? CarbonImmutable::parse($hennaDate)->startOfDay() : $wedding->subDays(2),
        ];

        $tasks = [];
        foreach (self::TASKS as [$key, $anchor, $daysBefore, $category, $en, $ar]) {
            $ideal = $anchors[$anchor]->subDays($daysBefore);
            // Late planners: anything already overdue is due today.
            $due = $ideal->lessThan($today) && $daysBefore > 0 ? $today : $ideal;
            $daysLeft = (int) $today->diffInDays($wedding->startOfDay(), false);

            $tasks[] = [
                'key' => $key,
                'title_en' => $en,
                'title_ar' => $ar,
                'due_date' => $due->toDateString(),
                'urgent' => $ideal->lessThan($today) && $daysBefore > 0,
                'category' => $category,
                'phase' => $this->phase($wedding, $due),
                'milestone' => $daysBefore === 0,
                'days_to_wedding' => $daysLeft,
            ];
        }

        usort($tasks, fn ($a, $b) => [$a['due_date'], $a['milestone']] <=> [$b['due_date'], $b['milestone']]);

        return [
            'wedding_date' => $wedding->toDateString(),
            'katb_date' => $anchors['katb']->toDateString(),
            'henna_date' => $anchors['henna']->toDateString(),
            'tasks' => $tasks,
        ];
    }

    private function phase(CarbonImmutable $wedding, CarbonImmutable $due): string
    {
        $days = (int) $due->diffInDays($wedding, false);

        return match (true) {
            $days >= 180 => '12-6_months',
            $days >= 90 => '6-3_months',
            $days >= 30 => '3-1_months',
            $days >= 7 => 'last_month',
            $days >= 1 => 'last_week',
            default => 'big_days',
        };
    }
}
