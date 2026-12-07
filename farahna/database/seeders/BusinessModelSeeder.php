<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\City;
use App\Models\CommissionAgreement;
use App\Models\Conversation;
use App\Models\FinancialLedgerTransaction;
use App\Models\Governorate;
use App\Models\Message;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PromotedListing;
use App\Models\Review;
use App\Models\ReviewEligibility;
use App\Models\SubscriptionPlan;
use App\Models\SupportComment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorAppointment;
use App\Models\VendorCategory;
use App\Models\VendorSubscription;
use App\Notifications\MarketplaceActivity;
use App\Services\MarketplaceBilling;
use App\Services\RefundService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class BusinessModelSeeder extends Seeder
{
    public function run(): void
    {
        $plans = collect([
            ['code' => 'starter', 'name' => 'Starter', 'monthly_price' => 0, 'commission_rate' => 10, 'promotion_credits' => 0, 'media_limit' => 12, 'analytics_enabled' => false, 'priority_support' => false, 'sort_order' => 1, 'features' => ['Public profile', 'Booking protection', 'WhatsApp notifications']],
            ['code' => 'growth', 'name' => 'Growth', 'monthly_price' => 999, 'commission_rate' => 7, 'promotion_credits' => 1, 'media_limit' => 40, 'analytics_enabled' => true, 'priority_support' => false, 'sort_order' => 2, 'features' => ['Analytics', 'One monthly promotion', 'Lower commission']],
            ['code' => 'pro', 'name' => 'Pro', 'monthly_price' => 1999, 'commission_rate' => 5, 'promotion_credits' => 3, 'media_limit' => 100, 'analytics_enabled' => true, 'priority_support' => true, 'sort_order' => 3, 'features' => ['Advanced analytics', 'Three monthly promotions', 'Priority support', 'Lowest commission']],
        ])->mapWithKeys(function ($attributes) {
            $plan = SubscriptionPlan::updateOrCreate(['code' => $attributes['code']], $attributes + ['is_active' => true]);

            return [$plan->code => $plan];
        });

        $dakahlia = Governorate::updateOrCreate(['slug' => 'dakahlia'], ['name_en' => 'Dakahlia', 'name_ar' => 'الدقهلية', 'is_active' => true]);
        $mansoura = City::updateOrCreate(['slug' => 'mansoura'], ['governorate_id' => $dakahlia->id, 'name_en' => 'Mansoura', 'name_ar' => 'المنصورة', 'is_active' => true]);
        $areas = collect([
            ['slug' => 'el-gomhoria-mansoura', 'name_en' => 'El Gomhoria', 'name_ar' => 'الجمهورية', 'latitude' => 31.0414, 'longitude' => 31.3785],
            ['slug' => 'el-mashaya-mansoura', 'name_en' => 'El Mashaya', 'name_ar' => 'المشاية', 'latitude' => 31.0465, 'longitude' => 31.3671],
            ['slug' => 'toriel-mansoura', 'name_en' => 'Toriel', 'name_ar' => 'توريل', 'latitude' => 31.0379, 'longitude' => 31.3920],
        ])->mapWithKeys(function ($attributes) use ($mansoura) {
            $area = Area::updateOrCreate(['slug' => $attributes['slug']], $attributes + ['city_id' => $mansoura->id, 'is_active' => true]);

            return [$area->slug => $area];
        });

        $cairoGov = Governorate::updateOrCreate(['slug' => 'cairo'], ['name_en' => 'Cairo', 'name_ar' => 'القاهرة', 'is_active' => false]);
        $cairo = City::updateOrCreate(['slug' => 'cairo-city'], ['governorate_id' => $cairoGov->id, 'name_en' => 'Cairo', 'name_ar' => 'القاهرة', 'is_active' => false]);
        $cairoArea = Area::updateOrCreate(['slug' => 'test-cairo-out-of-market'], ['city_id' => $cairo->id, 'name_en' => 'Test Cairo', 'name_ar' => 'القاهرة التجريبية', 'is_active' => false]);

        $categories = collect([
            ['slug' => 'hall', 'name_en' => 'Venues', 'name_ar' => 'قاعات', 'sort_order' => 1],
            ['slug' => 'photography', 'name_en' => 'Photography & Video', 'name_ar' => 'تصوير وفيديو', 'sort_order' => 2],
            ['slug' => 'makeup', 'name_en' => 'Makeup & Hair', 'name_ar' => 'مكياج وشعر', 'sort_order' => 3],
            ['slug' => 'dress', 'name_en' => 'Dresses', 'name_ar' => 'فساتين', 'sort_order' => 4],
        ])->mapWithKeys(function ($attributes) {
            $category = VendorCategory::updateOrCreate(['slug' => $attributes['slug']], $attributes);

            return [$category->slug => $category];
        });

        // Keep business-model fixtures in their own deterministic number range.
        // The legacy wedding_seed_data.sql fixture already owns +201000000001
        // and +201000000002, so reusing those numbers would violate the unique
        // users.phone constraint when both fixture sets share a development DB.
        $admin = $this->user('admin@farahna.test', 'Farahna Admin', 'admin', '+201099990001');
        $couple = $this->user('couple@farahna.test', 'Mansoura Couple', 'customer', '+201099990002');
        $starterOwner = $this->user('venue@farahna.test', 'Nile Garden Owner', 'vendor', '+201099990003');
        $growthOwner = $this->user('photo@farahna.test', 'Delta Lens Owner', 'vendor', '+201099990004');
        $proOwner = $this->user('makeup@farahna.test', 'Lamia Beauty Owner', 'vendor', '+201099990005');
        $outsideOwner = $this->user('outside@farahna.test', 'Outside Market Owner', 'vendor', '+201099990006');

        $vendors = collect([
            'starter' => [$starterOwner, $categories['hall'], $areas['el-mashaya-mansoura'], 'Nile Garden Mansoura', 'nile-garden-mansoura', 80000, 180000, 4.7],
            'growth' => [$growthOwner, $categories['photography'], $areas['el-gomhoria-mansoura'], 'Delta Lens Studio', 'delta-lens-mansoura', 18000, 55000, 4.9],
            'pro' => [$proOwner, $categories['makeup'], $areas['toriel-mansoura'], 'Lamia Bridal Beauty', 'lamia-bridal-mansoura', 7000, 22000, 4.8],
            'outside' => [$outsideOwner, $categories['hall'], $cairoArea, 'Outside Market Hall', 'outside-market-hall', 50000, 100000, 5.0],
        ])->mapWithKeys(function ($row, $key) {
            [$owner, $category, $area, $name, $slug, $min, $max, $rating] = $row;
            $vendor = Vendor::updateOrCreate(['slug' => $slug], [
                'user_id' => $owner->id, 'category_id' => $category->id, 'area_id' => $area->id,
                'business_name' => $name, 'tagline' => 'Verified Mansoura wedding professional',
                'description' => 'Test vendor for Farahna business-model acceptance scenarios.',
                'phone' => $owner->phone, 'status' => 'active', 'verification_status' => 'verified',
                'min_price' => $min, 'max_price' => $max, 'currency' => 'EGP', 'avg_rating' => $rating,
                'reviews_count' => 3, 'profile_completeness' => 100, 'published_at' => now()->subMonth(), 'is_sample' => true,
            ]);

            return [$key => $vendor];
        });

        foreach (['starter', 'growth', 'pro'] as $code) {
            $vendor = $vendors[$code];
            $plan = $plans[$code];
            VendorSubscription::where('vendor_id', $vendor->id)->where('subscription_plan_id', '!=', $plan->id)->delete();
            $subscription = VendorSubscription::updateOrCreate(
                ['vendor_id' => $vendor->id, 'subscription_plan_id' => $plan->id],
                ['status' => 'active', 'starts_at' => now()->subMonth(), 'ends_at' => null, 'auto_renew' => true,
                    'provider' => 'seed', 'provider_ref' => "seed-{$code}", 'promotion_credits_remaining' => $plan->promotion_credits,
                    'price_snapshot' => $plan->monthly_price, 'commission_rate_snapshot' => $plan->commission_rate]
            );
            CommissionAgreement::updateOrCreate(['vendor_id' => $vendor->id], [
                'commission_rate' => $plan->commission_rate, 'roi_threshold' => 0, 'roi_basis' => 'attributed_revenue',
                'cumulative_revenue' => 0, 'roi_reached' => true, 'roi_reached_at' => now()->subMonth(),
                'billing_active' => true, 'effective_from' => now()->subMonth()->toDateString(),
            ]);
            $vendor->setRelation('seed_subscription', $subscription);
        }

        $growthSub = VendorSubscription::where('vendor_id', $vendors['growth']->id)->latest('id')->firstOrFail();
        PromotedListing::updateOrCreate(['vendor_id' => $vendors['growth']->id, 'label' => 'Sponsored'], [
            'vendor_subscription_id' => $growthSub->id, 'placement' => 'search', 'status' => 'active',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(6), 'total_price' => 0,
            'used_plan_credit' => true, 'approved_by' => $admin->id, 'approved_at' => now()->subDay(),
        ]);
        PromotedListing::updateOrCreate(['vendor_id' => $vendors['starter']->id, 'label' => 'Expired Sponsored'], [
            'placement' => 'search', 'status' => 'completed', 'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDays(3), 'total_price' => 1050, 'used_plan_credit' => false,
            'approved_by' => $admin->id, 'approved_at' => now()->subDays(11),
        ]);

        foreach ($vendors->except('outside') as $code => $vendor) {
            $price = (float) $vendor->min_price;
            Package::updateOrCreate(['vendor_id' => $vendor->id, 'name' => 'Mansoura Essential'], [
                'description' => 'Transparent test package with a protected 20% deposit.', 'price' => $price,
                'price_type' => 'fixed', 'currency' => 'EGP', 'time_slot' => 'evening', 'day_type' => 'any',
                'inclusions' => ['Written scope', 'Protected deposit', 'Rescheduling terms'], 'is_active' => true,
            ]);
            $this->availabilitySlot($vendor, now()->addMonths(4)->toDateString(), 'evening', ['status' => 'available']);
            $this->availabilitySlot(
                $vendor,
                now()->addDays(7)->toDateString(),
                'daytime',
                ['starts_at' => '10:00', 'ends_at' => '16:00', 'status' => 'available', 'note' => 'CRM public free-time test case']
            );
            $this->availabilitySlot(
                $vendor,
                now()->addDays(14)->toDateString(),
                'evening',
                ['starts_at' => '17:00', 'ends_at' => '23:00', 'status' => 'available']
            );
        }

        $this->availabilitySlot(
            $vendors['growth'],
            now()->addDays(11)->toDateString(),
            'evening',
            ['starts_at' => '17:00', 'ends_at' => '23:00', 'status' => 'blocked', 'note' => 'Equipment maintenance']
        );
        VendorAppointment::updateOrCreate(
            ['vendor_id' => $vendors['growth']->id, 'title' => 'Pre-wedding consultation', 'date' => now()->addDays(10)->toDateString()],
            ['client_name' => 'Mariam Hassan', 'client_phone' => '+201001234567', 'time_slot' => 'daytime',
                'starts_at' => '11:00', 'ends_at' => '12:00', 'status' => 'scheduled', 'notes' => 'Review the photography timeline and shot list.']
        );

        $this->seedBookingCase($couple, $vendors['starter'], 'BKG-SEED-STARTER', 100000, 'deposit_paid', false);
        $this->seedBookingCase($couple, $vendors['growth'], 'BKG-SEED-GROWTH', 40000, 'deposit_paid', false);
        $this->seedBookingCase($couple, $vendors['pro'], 'BKG-SEED-COMPLETE', 20000, 'completed', true);
        $this->seedBookingCase($couple, $vendors['growth'], 'BKG-SEED-REVIEWED', 30000, 'completed', true);
        $this->seedBookingCase($couple, $vendors['starter'], 'BKG-SEED-DISPUTE', 60000, 'deposit_paid', false);

        $disputeBooking = Booking::where('reference', 'BKG-SEED-DISPUTE')->firstOrFail();
        BookingDispute::updateOrCreate(
            ['reference' => 'DSP-SEED-OPEN'],
            [
                'booking_id' => $disputeBooking->id,
                'opened_by' => $couple->id,
                'reason' => 'service_scope',
                'status' => 'open',
                'description' => 'The vendor requested a material scope change after the protected deposit was paid.',
                'evidence_media_ids' => [],
            ],
        );
        $disputeBooking->update(['protection_status' => 'disputed']);

        $reviewedBooking = Booking::where('reference', 'BKG-SEED-REVIEWED')->firstOrFail();
        $reviewEligibility = ReviewEligibility::where('booking_id', $reviewedBooking->id)->where('reviewer_id', $couple->id)->firstOrFail();
        $review = Review::updateOrCreate(
            ['review_eligibility_id' => $reviewEligibility->id],
            [
                'user_id' => $couple->id,
                'vendor_id' => $vendors['growth']->id,
                'booking_id' => $reviewedBooking->id,
                'rating' => 5,
                'rating_service' => 5,
                'rating_value' => 4,
                'rating_quality' => 5,
                'rating_punctuality' => 5,
                'title' => 'Professional Mansoura photography team',
                'comment' => 'The team arrived on time, followed the agreed scope, and delivered a calm wedding-day experience.',
                'response' => 'Thank you for trusting us with your wedding day.',
                'responded_at' => now()->subDay(),
                'is_verified' => true,
                'is_published' => true,
            ],
        );
        $reviewEligibility->update(['consumed_at' => $review->created_at]);
        $vendors['growth']->update(['avg_rating' => 5, 'reviews_count' => 1]);

        $chatBooking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $conversation = Conversation::firstOrCreate(['booking_id' => $chatBooking->id]);
        $conversation->participants()->syncWithoutDetaching([$couple->id, $growthOwner->id]);
        Message::firstOrCreate(
            ['conversation_id' => $conversation->id, 'client_id' => '10000000-0000-4000-8000-000000000001'],
            ['sender_id' => $couple->id, 'sequence' => 1, 'body' => 'Can we confirm the photography timeline for the wedding day?'],
        );
        Message::firstOrCreate(
            ['conversation_id' => $conversation->id, 'client_id' => '10000000-0000-4000-8000-000000000002'],
            ['sender_id' => $growthOwner->id, 'sequence' => 2, 'body' => 'Yes. I will send the detailed Mansoura schedule here today.'],
        );
        $conversation->update(['last_sequence' => 2, 'last_message_at' => now()]);
        $conversation->participants()->updateExistingPivot($couple->id, ['last_read_sequence' => 1]);
        $conversation->participants()->updateExistingPivot($growthOwner->id, ['last_read_sequence' => 2]);

        $supportTicket = SupportTicket::updateOrCreate(
            ['reference' => 'SUP-SEED-PAYMENT'],
            [
                'requester_id' => $couple->id,
                'assignee_id' => $admin->id,
                'booking_id' => $chatBooking->id,
                'category' => 'payment',
                'priority' => 'high',
                'status' => 'pending_customer',
                'subject' => 'Question about protected deposit and refund timing',
            ],
        );
        SupportComment::firstOrCreate(
            ['support_ticket_id' => $supportTicket->id, 'author_id' => $couple->id, 'body' => 'When will the protected deposit be returned if the vendor cancels?'],
            ['internal' => false],
        );
        SupportComment::firstOrCreate(
            ['support_ticket_id' => $supportTicket->id, 'author_id' => $admin->id, 'body' => 'Approved refunds return through the original payment method after provider confirmation.'],
            ['internal' => false],
        );

        $refundBooking = Booking::where('reference', 'BKG-SEED-STARTER')->firstOrFail();
        if (! PaymentRefund::whereHas('payment', fn ($query) => $query->where('booking_id', $refundBooking->id))->exists()) {
            app(RefundService::class)->request($refundBooking, $admin, 'Seeded partial cancellation refund for acceptance testing.', 5000);
        }

        if (! $couple->notifications()->where('data->kind', 'seed_welcome')->exists()) {
            $couple->notify(new MarketplaceActivity('seed_welcome', 'Welcome to Farahna Mansoura', 'Compare verified vendors and manage protected bookings from your dashboard.', '/dashboard'));
        }
        if (! $growthOwner->notifications()->where('data->kind', 'promotion_live')->exists()) {
            $growthOwner->notify(new MarketplaceActivity('promotion_live', 'Your promotion is live', 'Delta Lens Studio is currently shown as Sponsored in Mansoura search.', '/vendor/promotions', 'vendor', $vendors['growth']->id));
        }

        $this->command?->info('Mansoura business test data loaded. Password for all seeded users: Password123!');
    }

    private function user(string $email, string $name, string $role, string $phone): User
    {
        return User::withTrashed()->updateOrCreate(['email' => $email], [
            'name' => $name, 'phone' => $phone, 'password' => Hash::make('Password123!'),
            'role' => $role, 'locale' => 'ar', 'status' => 'active',
            'email_verified_at' => now(), 'phone_verified_at' => now(), 'deleted_at' => null,
        ]);
    }

    private function availabilitySlot(Vendor $vendor, string $date, string $timeSlot, array $attributes): AvailabilitySlot
    {
        // Date casts are stored as midnight timestamps by SQLite but as DATE
        // values by MySQL/PostgreSQL. A whereDate lookup keeps repeat seeding
        // portable instead of missing the row and violating the unique key.
        $slot = AvailabilitySlot::query()
            ->where('vendor_id', $vendor->id)
            ->whereDate('date', $date)
            ->where('time_slot', $timeSlot)
            ->first() ?? new AvailabilitySlot([
                'vendor_id' => $vendor->id,
                'date' => $date,
                'time_slot' => $timeSlot,
            ]);

        $slot->fill($attributes)->save();

        return $slot;
    }

    private function seedBookingCase(User $couple, Vendor $vendor, string $reference, float $total, string $status, bool $completed): void
    {
        $rate = (float) $vendor->activeSubscription()->firstOrFail()->commission_rate_snapshot;
        $fee = round($total * $rate / 100, 2);
        $booking = Booking::updateOrCreate(['reference' => $reference], [
            'user_id' => $couple->id, 'vendor_id' => $vendor->id, 'event_type' => 'wedding',
            'event_date' => ($completed ? now()->subWeek() : now()->addMonths(4))->toDateString(), 'time_slot' => 'evening',
            'total_amount' => $total, 'deposit_amount' => $total * .2, 'currency' => 'EGP',
            'status' => $status, 'payment_status' => $completed ? 'paid' : 'partial', 'amount_paid' => $completed ? $total : $total * .2,
            'commission_rate' => $rate, 'commission_amount' => $fee, 'platform_fee_amount' => min($fee, $total * .2),
            'vendor_payout_amount' => max(0, $total * .2 - $fee), 'protection_status' => 'protected',
            'confirmed_at' => now()->subWeeks(2),
            'payout_available_at' => $completed ? now()->subDays(6) : now()->addMonths(4)->addDay(),
            'vendor_agreed_at' => now()->subWeek(), 'customer_agreed_at' => now()->subWeek(),
            'cancellation_policy_snapshot' => config('marketplace.cancellation_policy'),
        ]);
        Payment::updateOrCreate(['provider_ref' => "seed-payment-{$reference}"], [
            'booking_id' => $booking->id, 'user_id' => $couple->id, 'amount' => $completed ? $total : $booking->deposit_amount,
            'amount_minor' => (int) round((float) ($completed ? $total : $booking->deposit_amount) * 100), 'currency' => 'EGP',
            'type' => $completed ? 'full' : 'deposit', 'provider' => 'test', 'status' => 'paid', 'paid_at' => now()->subWeek(),
        ]);
        app(MarketplaceBilling::class)->protect($booking);
        if ($completed) {
            if (FinancialLedgerTransaction::where('booking_id', $booking->id)->where('type', 'payout')->exists()) {
                $booking->forceFill(['vendor_payout_amount' => 0, 'protection_status' => 'released', 'payout_released_at' => $booking->payout_released_at ?? now()->subDay()])->saveQuietly();
            } elseif ($booking->fresh()->protection_status !== 'released') {
                app(MarketplaceBilling::class)->releasePayout($booking->fresh());
            }
            ReviewEligibility::updateOrCreate(['booking_id' => $booking->id, 'reviewer_id' => $couple->id], ['vendor_id' => $vendor->id, 'eligible_at' => now()->subDay()]);
        }
    }
}
