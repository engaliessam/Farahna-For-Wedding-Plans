<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\ReviewEligibility;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_customer_eligibility_feed_contains_pending_and_consumed_bookings(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $response = $this->actingAs($couple)->getJson('/api/v1/review-eligibilities')->assertOk();

        $this->assertTrue(collect($response->json('data'))->contains(fn ($item) => $item['booking']['reference'] === 'BKG-SEED-COMPLETE' && $item['consumed_at'] === null));
        $this->assertTrue(collect($response->json('data'))->contains(fn ($item) => $item['booking']['reference'] === 'BKG-SEED-REVIEWED' && $item['consumed_at'] !== null));
    }

    public function test_eligible_customer_can_submit_once_and_vendor_rating_is_recalculated(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $eligibility = ReviewEligibility::whereNull('consumed_at')->with('vendor')->firstOrFail();
        $payload = ['booking_id' => $eligibility->booking_id, 'rating' => 4, 'title' => 'Verified completed booking', 'comment' => 'The service matched the written agreement and was delivered on time.'];

        $this->actingAs($couple)->postJson('/api/v1/vendors/'.$eligibility->vendor_id.'/reviews', $payload)->assertCreated()->assertJsonPath('data.is_verified', true);
        $this->actingAs($couple)->postJson('/api/v1/vendors/'.$eligibility->vendor_id.'/reviews', $payload)->assertConflict();
        $this->assertSame(4.0, (float) $eligibility->vendor->fresh()->avg_rating);
        $this->assertSame(1, $eligibility->vendor->fresh()->reviews_count);
    }

    public function test_only_owning_vendor_can_respond_to_a_published_review(): void
    {
        $review = Review::whereNotNull('review_eligibility_id')->firstOrFail();
        $owner = $review->vendor->user;
        $other = User::where('email', 'venue@farahna.test')->firstOrFail();

        $this->actingAs($other)->patchJson('/api/v1/vendor/reviews/'.$review->id.'/respond', ['response' => 'Not allowed'])->assertNotFound();
        $this->actingAs($owner)->patchJson('/api/v1/vendor/reviews/'.$review->id.'/respond', ['response' => 'We appreciate your verified feedback.'])->assertOk()->assertJsonPath('data.response', 'We appreciate your verified feedback.');
    }

    public function test_admin_moderation_updates_public_rating_and_hides_review(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $review = Review::where('is_published', true)->firstOrFail();
        $vendor = Vendor::findOrFail($review->vendor_id);

        $this->actingAs($admin)->patchJson('/api/v1/admin/reviews/'.$review->id.'/moderate', [
            'is_published' => false,
            'reason' => 'The review contains personal contact details and requires redaction before publication.',
        ])->assertOk()->assertJsonPath('data.is_published', false);

        $this->assertSame(0, $vendor->fresh()->reviews_count);
        $this->getJson('/api/v1/vendors/'.$vendor->id.'/reviews')->assertOk()->assertJsonCount(0, 'data');
    }
}
