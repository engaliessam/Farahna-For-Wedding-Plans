<?php

namespace Tests\Feature;

use App\Models\BookingDispute;
use App\Models\DisputeEvidence;
use App\Models\User;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DisputeCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_dispute_queue_is_scoped_for_customer_vendor_and_admin(): void
    {
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = User::where('email', 'venue@farahna.test')->firstOrFail();
        $unrelatedVendor = User::where('email', 'photo@farahna.test')->firstOrFail();
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();

        $this->actingAs($couple)->getJson('/api/v1/disputes?status=open')->assertOk()->assertJsonPath('data.0.reference', 'DSP-SEED-OPEN');
        $this->actingAs($vendor)->getJson('/api/v1/disputes?status=open')->assertOk()->assertJsonPath('data.0.reference', 'DSP-SEED-OPEN');
        $this->actingAs($unrelatedVendor)->getJson('/api/v1/disputes?status=open')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson('/api/v1/disputes?status=open')->assertOk()->assertJsonPath('data.0.booking.reference', 'BKG-SEED-DISPUTE');
    }

    public function test_admin_no_action_resolution_updates_queue_and_notifies_parties(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $dispute = BookingDispute::where('reference', 'DSP-SEED-OPEN')->firstOrFail();

        $this->actingAs($admin)->patchJson('/api/v1/admin/disputes/'.$dispute->id.'/resolve', [
            'resolution' => 'no_action',
            'notes' => 'The accepted agreement matches the documented scope and no financial adjustment is required.',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->assertSame('protected', $dispute->booking->fresh()->protection_status);
        $this->assertSame(1, $couple->notifications()->where('data->kind', 'dispute_resolved')->count());
    }

    public function test_evidence_is_reserved_under_the_case_lock_and_duplicate_bytes_are_rejected(): void
    {
        Storage::fake('local');
        config()->set('filesystems.default', 'local');
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $dispute = BookingDispute::where('reference', 'DSP-SEED-OPEN')->firstOrFail();

        $this->actingAs($couple)->post('/api/v1/disputes/'.$dispute->id.'/evidence', [
            'files' => [UploadedFile::fake()->createWithContent('scope.txt', 'signed scope evidence')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($couple)->post('/api/v1/disputes/'.$dispute->id.'/evidence', [
            'files' => [UploadedFile::fake()->createWithContent('duplicate.txt', 'signed scope evidence')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('files');

        $this->assertSame(1, DisputeEvidence::where('booking_dispute_id', $dispute->id)->count());
        Storage::disk('local')->assertExists($dispute->evidence()->firstOrFail()->storage_path);
    }

    public function test_closed_dispute_rejects_evidence_before_any_object_is_stored(): void
    {
        Storage::fake('local');
        config()->set('filesystems.default', 'local');
        $couple = User::where('email', 'couple@farahna.test')->firstOrFail();
        $dispute = BookingDispute::where('reference', 'DSP-SEED-OPEN')->firstOrFail();
        $dispute->update(['status' => 'resolved', 'resolution' => 'no_action', 'resolved_at' => now()]);

        $this->actingAs($couple)->post('/api/v1/disputes/'.$dispute->id.'/evidence', [
            'files' => [UploadedFile::fake()->createWithContent('late.txt', 'late evidence')],
        ], ['Accept' => 'application/json'])->assertConflict();

        $this->assertSame(0, DisputeEvidence::where('booking_dispute_id', $dispute->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
