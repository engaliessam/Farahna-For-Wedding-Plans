<?php

namespace Tests\Feature;

use App\Models\AvailabilityHold;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorAppointment;
use App\Services\QuoteWorkflow;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VendorCrmCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_public_calendar_exposes_only_free_periods_without_private_data(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $freeDate = now()->addDays(22)->toDateString();
        $busyDate = now()->addDays(23)->toDateString();

        foreach ([$freeDate, $busyDate] as $date) {
            AvailabilitySlot::create([
                'vendor_id' => $vendor->id, 'date' => $date, 'time_slot' => 'daytime',
                'starts_at' => '10:00', 'ends_at' => '16:00', 'status' => 'available',
            ]);
        }
        VendorAppointment::create([
            'vendor_id' => $vendor->id, 'title' => 'Private client meeting', 'client_name' => 'Private Person',
            'client_phone' => '+201111111111', 'date' => $busyDate, 'time_slot' => 'daytime',
            'starts_at' => '11:00', 'ends_at' => '12:00', 'status' => 'scheduled', 'notes' => 'Never public',
        ]);

        $response = $this->getJson("/api/v1/vendors/{$vendor->slug}/availability?from={$freeDate}&to={$busyDate}")
            ->assertOk()
            ->assertJsonPath('data.slots.0.date', $freeDate)
            ->assertJsonMissing(['date' => $busyDate]);

        $this->assertStringNotContainsString('Private Person', $response->getContent());
        $this->assertStringNotContainsString('Never public', $response->getContent());
    }

    public function test_public_calendar_batches_conflicts_without_changing_overlap_semantics(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $dates = collect(range(20, 119))->map(fn (int $days) => now()->addDays($days)->toDateString())->values();

        foreach ($dates as $date) {
            AvailabilitySlot::create([
                'vendor_id' => $vendor->id,
                'date' => $date,
                'time_slot' => 'daytime',
                'status' => 'available',
            ]);
        }

        AvailabilitySlot::create([
            'vendor_id' => $vendor->id,
            'date' => $dates[1],
            'time_slot' => 'full_day',
            'status' => 'blocked',
        ]);
        VendorAppointment::create([
            'vendor_id' => $vendor->id,
            'title' => 'Scheduled full-day conflict',
            'date' => $dates[2],
            'time_slot' => 'full_day',
            'status' => 'scheduled',
        ]);
        Booking::create([
            'reference' => 'BKG-CAL-BATCH',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'event_type' => 'wedding',
            'event_date' => $dates[3],
            'time_slot' => 'full_day',
            'total_amount' => 1000,
            'currency' => 'EGP',
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
        ]);

        $inquiry = Inquiry::create([
            'reference' => 'INQ-CAL-HOLD',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'event_type' => 'wedding',
            'event_date' => $dates[4],
            'time_slot' => 'full_day',
            'status' => 'quoted',
        ]);
        $quote = Quote::create([
            'inquiry_id' => $inquiry->id,
            'vendor_id' => $vendor->id,
            'customer_id' => $customer->id,
            'status' => 'sent',
            'latest_version' => 1,
        ]);
        $version = QuoteVersion::create([
            'quote_id' => $quote->id,
            'version' => 1,
            'created_by' => $owner->id,
            'event_date' => $dates[4],
            'time_slot' => 'full_day',
            'total_amount' => 1000,
            'deposit_amount' => 200,
            'currency' => 'EGP',
            'terms_snapshot' => ['scope' => 'Calendar batching test'],
            'payload_hash' => hash('sha256', 'calendar-batch-hold'),
            'valid_until' => now()->addHour(),
            'sent_at' => now(),
        ]);
        AvailabilityHold::create([
            'public_id' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'quote_version_id' => $version->id,
            'customer_id' => $customer->id,
            'event_date' => $dates[4],
            'time_slot' => 'full_day',
            'status' => 'active',
            'expires_at' => now()->addHour(),
        ]);

        // These do not overlap an available daytime slot and must stay public.
        AvailabilitySlot::create([
            'vendor_id' => $vendor->id,
            'date' => $dates[5],
            'time_slot' => 'evening',
            'status' => 'blocked',
        ]);
        VendorAppointment::create([
            'vendor_id' => $vendor->id,
            'title' => 'Cancelled appointment',
            'date' => $dates[6],
            'time_slot' => 'full_day',
            'status' => 'cancelled',
        ]);

        DB::enableQueryLog();
        $response = $this->getJson('/api/v1/vendors/'.$vendor->slug.'/availability?'.http_build_query([
            'from' => $dates->first(),
            'to' => $dates->last(),
        ]))->assertOk();
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $publicDates = collect($response->json('data.slots'))->pluck('date');
        $this->assertCount(96, $publicDates);
        foreach ($dates->slice(1, 4) as $busyDate) {
            $this->assertFalse($publicDates->contains($busyDate));
        }
        $this->assertTrue($publicDates->contains($dates[5]));
        $this->assertTrue($publicDates->contains($dates[6]));
        $this->assertLessThanOrEqual(8, $queryCount, "Public calendar executed {$queryCount} queries.");
    }

    public function test_vendor_can_create_edit_and_delete_calendar_records_but_another_vendor_cannot(): void
    {
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $otherOwner = User::where('email', 'venue@farahna.test')->firstOrFail();
        $date = now()->addDays(25)->toDateString();

        $slot = $this->actingAs($owner)->postJson('/api/v1/vendor/crm/availability', [
            'date' => $date, 'time_slot' => 'evening', 'starts_at' => '18:00', 'ends_at' => '22:00',
            'status' => 'available', 'price_override' => 15000, 'note' => 'Premium date',
        ])->assertCreated()->json('data');

        $this->actingAs($otherOwner)->patchJson('/api/v1/vendor/crm/availability/'.$slot['id'], [
            'date' => $date, 'time_slot' => 'evening', 'status' => 'blocked',
        ])->assertNotFound();

        $this->actingAs($owner)->patchJson('/api/v1/vendor/crm/availability/'.$slot['id'], [
            'date' => $date, 'time_slot' => 'evening', 'starts_at' => '18:30', 'ends_at' => '22:30',
            'status' => 'blocked', 'note' => 'Owner blocked it',
        ])->assertOk()->assertJsonPath('data.status', 'blocked');

        $appointment = $this->actingAs($owner)->postJson('/api/v1/vendor/crm/appointments', [
            'title' => 'Package consultation', 'client_name' => 'Salma', 'date' => now()->addDays(26)->toDateString(),
            'time_slot' => 'daytime', 'starts_at' => '10:00', 'ends_at' => '11:00', 'status' => 'scheduled',
        ])->assertCreated()->json('data');

        $this->actingAs($owner)->deleteJson('/api/v1/vendor/crm/appointments/'.$appointment['id'])->assertNoContent();
        $this->actingAs($owner)->deleteJson('/api/v1/vendor/crm/availability/'.$slot['id'])->assertNoContent();
        $this->assertSoftDeleted('vendor_appointments', ['id' => $appointment['id']]);
        $this->assertDatabaseMissing('availability_slots', ['id' => $slot['id']]);
    }

    public function test_crm_shows_system_reservations_and_rejects_conflicting_manual_appointments(): void
    {
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $booking = Booking::where('reference', 'BKG-SEED-GROWTH')->firstOrFail();
        $date = $booking->event_date->toDateString();

        $this->actingAs($owner)->getJson("/api/v1/vendor/crm/calendar?from={$date}&to={$date}")
            ->assertOk()
            ->assertJsonFragment(['reference' => 'BKG-SEED-GROWTH']);

        $this->actingAs($owner)->postJson('/api/v1/vendor/crm/appointments', [
            'title' => 'Conflicting manual reservation', 'date' => $date, 'time_slot' => 'evening',
            'starts_at' => '18:00', 'ends_at' => '20:00', 'status' => 'scheduled',
        ])->assertUnprocessable()->assertJsonValidationErrors('appointment');
    }

    public function test_exact_half_open_intervals_propagate_to_holds_and_bookings_and_allow_adjacency(): void
    {
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $date = now()->addDays(150)->toDateString();
        $inquiry = Inquiry::create([
            'reference' => 'INQ-EXACT-INTERVAL',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'event_type' => 'wedding',
            'event_date' => $date,
            'time_slot' => 'daytime',
            'status' => 'new',
        ]);

        $version = app(QuoteWorkflow::class)->createVersion($inquiry, $owner, [
            'event_date' => $date,
            'time_slot' => 'daytime',
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'total_amount' => 5000,
            'deposit_amount' => 1000,
            'currency' => 'EGP',
            'valid_until' => now()->addDay(),
        ]);
        $booking = app(QuoteWorkflow::class)->accept($version, $customer);

        $this->assertSame('10:00:00', $version->fresh()->starts_at);
        $this->assertSame('11:00:00', $booking->fresh()->ends_at);
        $this->assertDatabaseHas('availability_holds', [
            'id' => $booking->availability_hold_id,
            'starts_at' => '10:00:00',
            'ends_at' => '11:00:00',
        ]);

        // [10:00, 11:00) and [11:00, 12:00) are adjacent, even though the
        // display categories differ, and therefore may coexist.
        $this->actingAs($owner)->postJson('/api/v1/vendor/crm/appointments', [
            'title' => 'Adjacent consultation',
            'date' => $date,
            'time_slot' => 'evening',
            'starts_at' => '11:00',
            'ends_at' => '12:00',
            'status' => 'scheduled',
        ])->assertCreated();

        // Clock overlap, rather than the category label, is authoritative.
        $this->actingAs($owner)->postJson('/api/v1/vendor/crm/appointments', [
            'title' => 'Cross-category overlap',
            'date' => $date,
            'time_slot' => 'evening',
            'starts_at' => '10:30',
            'ends_at' => '11:30',
            'status' => 'scheduled',
        ])->assertUnprocessable()->assertJsonValidationErrors('appointment');
    }

    public function test_public_bookability_allows_adjacent_blocks_but_rejects_clock_overlap(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $date = now()->addDays(151)->toDateString();
        AvailabilitySlot::create([
            'vendor_id' => $vendor->id,
            'date' => $date,
            'time_slot' => 'daytime',
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'status' => 'available',
        ]);
        AvailabilitySlot::create([
            'vendor_id' => $vendor->id,
            'date' => $date,
            'time_slot' => 'evening',
            'starts_at' => '11:00',
            'ends_at' => '12:00',
            'status' => 'blocked',
        ]);

        $this->getJson("/api/v1/vendors/{$vendor->slug}/availability?from={$date}&to={$date}")
            ->assertOk()->assertJsonPath('data.slots.0.date', $date);

        AvailabilitySlot::create([
            'vendor_id' => $vendor->id,
            'date' => $date,
            'time_slot' => 'evening',
            'starts_at' => '10:30',
            'ends_at' => '11:30',
            'status' => 'blocked',
        ]);
        $this->getJson("/api/v1/vendors/{$vendor->slug}/availability?from={$date}&to={$date}")
            ->assertOk()->assertJsonCount(0, 'data.slots');
    }
}
