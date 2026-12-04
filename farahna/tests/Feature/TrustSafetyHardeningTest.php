<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Booking;
use App\Models\Review;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrustSafetyHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_pending_media_is_private_and_approved_media_uses_a_public_projection(): void
    {
        Storage::fake('local');
        config()->set('filesystems.default', 'local');
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();

        $media = $this->actingAs($owner)->post('/api/v1/vendors/'.$vendor->id.'/media', [
            'file' => UploadedFile::fake()->createWithContent(
                'venue.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
            ),
            'alt_text' => 'Wedding venue entrance',
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.moderation_status', 'pending')
            ->assertJsonMissingPath('data.storage_path')
            ->json('data');

        $this->getJson('/api/v1/vendors/'.$vendor->slug)->assertOk()->assertJsonCount(0, 'data.media');

        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $this->actingAs($admin)->patchJson('/api/v1/admin/media/'.$media['id'].'/moderate', [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.moderation_status', 'approved');

        $public = $this->getJson('/api/v1/vendors/'.$vendor->slug)->assertOk()->json('data.media.0');
        $this->assertSame('Wedding venue entrance', $public['alt_text']);
        $this->assertArrayHasKey('content_url', $public);
        $this->assertArrayNotHasKey('storage_path', $public);
        $this->assertArrayNotHasKey('storage_disk', $public);
        $this->assertDatabaseHas('moderation_actions', ['subject_id' => $media['id'], 'action' => 'approve']);
    }

    public function test_vendor_approval_and_suspension_are_explicit_atomic_audited_transitions(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $vendor = Vendor::where('slug', 'nile-garden-mansoura')->firstOrFail();
        $vendor->update(['status' => 'pending', 'published_at' => null]);

        $this->actingAs($admin)->patchJson('/api/v1/admin/vendors/'.$vendor->id.'/approve', [
            'commission_rate' => 7,
            'roi_threshold' => 50000,
            'roi_basis' => 'attributed_revenue',
            'reason' => 'Identity and listing evidence were reviewed.',
        ])->assertOk()->assertJsonPath('data.status', 'active');

        $agreement = $vendor->fresh()->commissionAgreement;
        $this->assertSame(50000.0, (float) $agreement->roi_threshold);
        $this->assertFalse($agreement->roi_reached);
        $this->assertFalse($agreement->billing_active);
        $this->assertDatabaseHas('vendor_status_logs', ['vendor_id' => $vendor->id, 'to_status' => 'active']);

        $this->actingAs($admin)->patchJson('/api/v1/admin/vendors/'.$vendor->id.'/suspend', [
            'status' => 'suspended',
            'reason' => 'A documented safety investigation requires temporary suspension.',
        ])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertDatabaseHas('audit_events', ['action' => 'vendor.status_changed', 'subject_id' => $vendor->id]);
    }

    public function test_unverified_reviews_are_not_part_of_the_public_trust_score_or_feed(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $review = Review::create([
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'rating' => 1,
            'title' => 'Imported unverified review',
            'is_verified' => false,
            'is_published' => true,
        ]);

        $ids = collect($this->getJson('/api/v1/vendors/'.$vendor->id.'/reviews')->assertOk()->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($review->id));
    }

    public function test_completed_booking_advances_roi_once_and_activates_future_billing(): void
    {
        $booking = Booking::where('reference', 'BKG-SEED-STARTER')->firstOrFail();
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $agreement = $booking->vendor->commissionAgreement;
        $agreement->update([
            'cumulative_revenue' => 0,
            'roi_threshold' => $booking->total_amount,
            'roi_reached' => false,
            'roi_reached_at' => null,
            'billing_active' => false,
        ]);
        $booking->forceFill([
            'event_date' => today()->subDay(),
            'status' => 'deposit_paid',
            'amount_paid' => max(1, (float) $booking->amount_paid),
        ])->saveQuietly();

        $this->actingAs($owner)->patchJson('/api/v1/bookings/'.$booking->id.'/complete')
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $agreement->refresh();
        $this->assertSame((float) $booking->total_amount, (float) $agreement->cumulative_revenue);
        $this->assertTrue($agreement->roi_reached);
        $this->assertTrue($agreement->billing_active);
        $this->assertTrue($booking->commissionRecord->fresh()->roi_applied);

        $this->actingAs($owner)->patchJson('/api/v1/bookings/'.$booking->id.'/complete')->assertConflict();
        $this->assertSame((float) $booking->total_amount, (float) $agreement->fresh()->cumulative_revenue);
    }

    public function test_account_appeal_restores_only_the_listing_suspended_by_that_account_action(): void
    {
        Queue::fake([SendWhatsAppMessage::class]);
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();

        $token = $this->actingAs($admin)->postJson('/api/v1/admin/users/'.$owner->id.'/suspend', [
            'reason' => 'Repeated policy violations require an account-level review.',
        ])->assertOk()->json('appeal_token');
        $this->assertSame('suspended', $owner->fresh()->status);
        $this->assertSame('suspended', $vendor->fresh()->status);

        $appealId = $this->postJson('/api/v1/account/appeals', [
            'email' => $owner->email,
            'token' => $token,
            'body' => 'I have reviewed the policy and supplied corrected ownership evidence for reconsideration.',
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin)->patchJson('/api/v1/admin/suspension-appeals/'.$appealId, [
            'decision' => 'approved',
            'reason' => 'The corrected evidence resolves the suspension concerns.',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('active', $owner->fresh()->status);
        $this->assertSame('active', $vendor->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'account.appeal_decided', 'subject_id' => $appealId]);
    }
}
