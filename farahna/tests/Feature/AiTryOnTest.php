<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Dress virtual try-on (#3) against a faked fal.ai FASHN endpoint. */
class AiTryOnTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Media $dress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
        Storage::fake('local');
        config(['services.fal.tryon_enabled' => true, 'services.fal.key' => 'test-fal-key', 'services.fal.tryon_daily_limit' => 2]);

        $this->customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = Vendor::where('slug', 'lamia-bridal-mansoura')->firstOrFail();
        $vendor->update(['category_id' => VendorCategory::where('slug', 'dress')->value('id')]);

        Storage::disk('local')->put('vendors/dress.jpg', self::png(400, 600));
        $this->dress = $vendor->media()->create([
            'type' => 'image', 'storage_disk' => 'local', 'storage_path' => 'vendors/dress.jpg',
            'mime_type' => 'image/jpeg', 'moderation_status' => 'approved', 'url' => '',
        ]);
    }

    /** A valid grey PNG built without GD (not installed on every dev machine). */
    private static function png(int $w, int $h): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $raw = str_repeat(chr(0).str_repeat(chr(128), $w), $h);

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress($raw)).$chunk('IEND', '');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'person_image' => UploadedFile::fake()->createWithContent('me.png', self::png(600, 900)),
            'media_id' => $this->dress->id,
            'consent' => '1',
        ], $overrides);
    }

    public function test_status_and_endpoint_report_not_configured_without_key(): void
    {
        config(['services.fal.key' => null]);
        $this->getJson('/api/v1/ai/status')->assertOk()->assertJsonPath('data.try_on', false);
        config(['services.fal.key' => 'test-fal-key', 'services.fal.tryon_enabled' => false]);
        $this->getJson('/api/v1/ai/status')->assertOk()->assertJsonPath('data.try_on', false);
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('code', 'not_configured');
    }

    public function test_try_on_sends_both_images_and_returns_result_without_storing_photo(): void
    {
        Http::fake(['fal.run/*' => Http::response(['images' => [['url' => 'data:image/jpeg;base64,AAAA']]])]);
        $filesBefore = Storage::disk('local')->allFiles();

        $this->getJson('/api/v1/ai/status')->assertJsonPath('data.try_on', true);
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.image', 'data:image/jpeg;base64,AAAA')->assertJsonPath('data.remaining', 1);

        Http::assertSent(function (HttpRequest $request) {
            return $request->hasHeader('Authorization', 'Key test-fal-key')
                && str_starts_with($request['model_image'], 'data:image/')
                && str_starts_with($request['garment_image'], 'data:image/jpeg;base64,')
                && $request['category'] === 'one-pieces'
                && $request['sync_mode'] === true;
        });
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles());
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'try_on', 'user_id' => $this->customer->id, 'status' => 'ok']);
    }

    public function test_requires_consent_customer_role_and_a_dress_photo(): void
    {
        Http::fake();
        $vendorUser = User::where('email', 'photo@farahna.test')->firstOrFail();
        $headers = ['Accept' => 'application/json'];

        $this->post('/api/v1/ai/try-on', $this->payload(), $headers)->assertUnauthorized();
        $this->actingAs($vendorUser)->post('/api/v1/ai/try-on', $this->payload(), $headers)->assertForbidden();
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(['consent' => '0']), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('consent');

        $hallMedia = Vendor::where('slug', 'nile-garden-mansoura')->firstOrFail()->media()->create([
            'type' => 'image', 'storage_disk' => 'local', 'storage_path' => 'vendors/dress.jpg',
            'mime_type' => 'image/jpeg', 'moderation_status' => 'approved', 'url' => '',
        ]);
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(['media_id' => $hallMedia->id]), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'not_a_dress');

        $this->dress->update(['moderation_status' => 'pending']);
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'not_a_dress');
        Http::assertNothingSent();
    }

    public function test_daily_cap_and_provider_failure(): void
    {
        Http::fake(['fal.run/*' => Http::sequence()
            ->push(['detail' => 'Exhausted balance'], 403)
            ->push(['images' => [['url' => 'data:image/jpeg;base64,AAAA']]])
            ->push(['images' => [['url' => 'data:image/jpeg;base64,AAAA']]])]);
        $headers = ['Accept' => 'application/json'];

        // A provider failure does not use up one of the day's tries.
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), $headers)
            ->assertStatus(502)->assertJsonPath('code', 'provider_unavailable');
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), $headers)->assertOk()->assertJsonPath('data.remaining', 1);
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), $headers)->assertOk()->assertJsonPath('data.remaining', 0);
        $this->actingAs($this->customer)->post('/api/v1/ai/try-on', $this->payload(), $headers)
            ->assertStatus(429)->assertJsonPath('code', 'daily_limit');
    }
}
