<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Vendor;
use App\Models\VendorAppointment;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_search_is_case_insensitive_and_treats_like_wildcards_as_text(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $vendor->update([
            'business_name' => 'Delta 100% Lens_Studio',
            'description' => null,
        ]);

        $literalPercent = $this->getJson('/api/v1/vendors?'.http_build_query(['q' => '%']))
            ->assertOk()
            ->json('data');
        $this->assertSame([$vendor->id], collect($literalPercent)->pluck('id')->all());

        $literalUnderscore = $this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'LENS_STUDIO']))
            ->assertOk()
            ->json('data');
        $this->assertSame([$vendor->id], collect($literalUnderscore)->pluck('id')->all());

        $englishArea = $this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'EL GOMHORIA']))
            ->assertOk()
            ->json('data');
        $this->assertSame([$vendor->id], collect($englishArea)->pluck('id')->all());

        $arabicArea = $this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'المشاية']))
            ->assertOk()
            ->json('data');
        $this->assertSame(
            [Vendor::where('slug', 'nile-garden-mansoura')->firstOrFail()->id],
            collect($arabicArea)->pluck('id')->all(),
        );

        $this->assertCount(
            3,
            $this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'MANSOURA']))
                ->assertOk()
                ->json('data'),
        );
        $this->assertCount(
            3,
            $this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'المنصورة']))
                ->assertOk()
                ->json('data'),
        );
    }

    public function test_radius_filter_and_distance_sort_work_on_sqlite_without_math_functions(): void
    {
        $near = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $second = Vendor::where('slug', 'nile-garden-mansoura')->firstOrFail();
        $far = Vendor::where('slug', 'lamia-bridal-mansoura')->firstOrFail();
        $near->update(['latitude' => 31.0414, 'longitude' => 31.3785]);
        $second->update(['latitude' => 31.0465, 'longitude' => 31.3671]);
        $far->update(['latitude' => 31.5000, 'longitude' => 31.7000]);

        $response = $this->getJson('/api/v1/vendors?'.http_build_query([
            'lat' => 31.0414,
            'lng' => 31.3785,
            'radius_km' => 3,
            'sort' => 'distance',
        ]))->assertOk();

        $this->assertSame(
            ['delta-lens-mansoura', 'nile-garden-mansoura'],
            collect($response->json('data'))->pluck('slug')->all(),
        );
        $this->assertEquals(0.0, $response->json('data.0.distance_km'));
        $this->assertGreaterThan(0, $response->json('data.1.distance_km'));
    }

    public function test_discovery_uses_an_approved_cover_or_approved_fallback_only(): void
    {
        $vendor = Vendor::where('slug', 'nile-garden-mansoura')->firstOrFail();
        $vendor->update(['cover_image_url' => 'https://unsafe.example/legacy-cover.jpg']);
        $pendingCover = $vendor->media()->create($this->mediaAttributes('pending-cover', 'pending', true, 0));
        $approvedFallback = $vendor->media()->create($this->mediaAttributes('approved-fallback', 'approved', false, 5));
        $vendor->media()->create($this->mediaAttributes('approved-later', 'approved', false, 10));

        $listing = collect($this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'Nile Garden']))
            ->assertOk()->json('data'))->firstWhere('id', $vendor->id);

        $this->assertSame(route('media.public-content', $approvedFallback), $listing['cover_image_url']);
        $this->assertSame([$approvedFallback->id], collect($listing['media'])->pluck('id')->all());
        $this->assertNotSame(route('media.public-content', $pendingCover), $listing['cover_image_url']);

        $approvedCover = $vendor->media()->create($this->mediaAttributes('approved-cover', 'approved', true, 99));
        $listing = collect($this->getJson('/api/v1/vendors?'.http_build_query(['q' => 'Nile Garden']))
            ->assertOk()->json('data'))->firstWhere('id', $vendor->id);

        $this->assertSame(route('media.public-content', $approvedCover), $listing['cover_image_url']);
        $this->assertSame([$approvedCover->id], collect($listing['media'])->pluck('id')->all());
    }

    public function test_available_on_uses_actual_public_bookability(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $date = now()->addDays(155)->toDateString();
        AvailabilitySlot::create([
            'vendor_id' => $vendor->id,
            'date' => $date,
            'time_slot' => 'daytime',
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'status' => 'available',
        ]);
        $appointment = VendorAppointment::create([
            'vendor_id' => $vendor->id,
            'title' => 'Operational conflict',
            'date' => $date,
            'time_slot' => 'evening',
            'starts_at' => '10:30',
            'ends_at' => '11:30',
            'status' => 'scheduled',
        ]);

        $query = '/api/v1/vendors?'.http_build_query([
            'available_on' => $date,
            'q' => 'Delta Lens',
        ]);
        $this->getJson($query)->assertOk()->assertJsonCount(0, 'data');

        $appointment->update(['status' => 'cancelled']);
        $this->getJson($query)->assertOk()->assertJsonPath('data.0.id', $vendor->id);
    }

    private function mediaAttributes(string $name, string $status, bool $cover, int $sortOrder): array
    {
        return [
            'type' => 'image',
            'url' => 'private://sha256/'.hash('sha256', $name),
            'storage_disk' => 'local',
            'storage_path' => 'vendors/testing/'.$name.'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 100,
            'is_cover' => $cover,
            'sort_order' => $sortOrder,
            'moderation_status' => $status,
        ];
    }
}
