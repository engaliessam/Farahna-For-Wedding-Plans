<?php

namespace Tests\Feature;

use App\Models\BookingDispute;
use App\Models\User;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
