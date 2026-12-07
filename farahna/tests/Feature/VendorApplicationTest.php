<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Media;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
        config(['auth_security.otp.expose_dev_code' => true]);
    }

    private function newVendorUser(): User
    {
        return User::forceCreate([
            'name' => 'Nour Studio',
            'email' => 'nour@example.test',
            'password' => 'secret-pass-123',
            'role' => 'vendor',
            'locale' => 'ar',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'استوديو نور',
            'category_id' => VendorCategory::where('slug', 'photography')->value('id'),
            'area_id' => Area::where('slug', 'toriel-mansoura')->value('id'),
            'address_line' => 'شارع الجمهورية',
            'description' => 'تصوير أفراح وخطوبة في المنصورة.',
            'phone' => '01012345678',
            'min_price' => 5000,
            'max_price' => 15000,
        ], $overrides);
    }

    public function test_vendor_signs_up_gets_reviewed_and_is_approved(): void
    {
        $user = $this->newVendorUser();
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();

        $this->actingAs($user)->getJson('/api/v1/vendor/application')
            ->assertOk()->assertJsonPath('data', null)
            ->assertJsonCount(4, 'options.categories');

        $this->actingAs($user)->postJson('/api/v1/vendor/application', $this->form(['code' => '000000']))
            ->assertStatus(422);

        $code = $this->actingAs($user)->postJson('/api/v1/vendor/application/phone-otp', ['phone' => '01012345678'])
            ->assertOk()->json('dev_code');

        $vendorId = $this->actingAs($user)->postJson('/api/v1/vendor/application', $this->form(['code' => $code]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        $vendor = Vendor::findOrFail($vendorId);
        $this->assertSame('self_signup', $vendor->source);
        $this->assertFalse($vendor->is_sample);
        $this->assertNotSame('', $vendor->slug);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);

        // Not public while pending.
        $this->getJson('/api/v1/vendors/'.$vendor->slug)->assertNotFound();

        Storage::fake(config('filesystems.default'));
        $this->actingAs($user)->post('/api/v1/vendors/'.$vendorId.'/media', [
            'file' => UploadedFile::fake()->image('hall.jpg', 1200, 800),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($admin)->getJson('/api/v1/admin/vendors/'.$vendorId.'/application')
            ->assertOk()->assertJsonCount(1, 'data.media')
            ->assertJsonPath('data.owner.email', 'nour@example.test');

        $this->actingAs($admin)->patchJson('/api/v1/admin/vendors/'.$vendorId.'/approve', ['reason' => 'Checked by phone'])
            ->assertOk();

        $vendor->refresh();
        $this->assertSame('active', $vendor->status);
        $this->assertSame('approved', Media::where('mediable_id', $vendorId)->value('moderation_status'));
        $this->assertTrue((bool) Media::where('mediable_id', $vendorId)->value('is_cover'));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $user->id]);
        $this->getJson('/api/v1/vendors/'.$vendor->slug)->assertOk();
    }

    public function test_rejected_vendor_sees_reason_and_can_resubmit(): void
    {
        $user = $this->newVendorUser();
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $code = $this->actingAs($user)->postJson('/api/v1/vendor/application/phone-otp', ['phone' => '01012345678'])->json('dev_code');
        $vendorId = $this->actingAs($user)->postJson('/api/v1/vendor/application', $this->form(['code' => $code]))->json('data.id');

        $this->actingAs($admin)->patchJson('/api/v1/admin/vendors/'.$vendorId.'/reject', ['reason' => 'Please add real photos of your work.'])
            ->assertOk();

        $this->actingAs($user)->getJson('/api/v1/vendor/application')
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Please add real photos of your work.');

        $this->actingAs($user)->putJson('/api/v1/vendor/application', ['description' => 'وصف جديد بصور حقيقية'])
            ->assertOk()->assertJsonPath('data.status', 'pending');

        // A second application from the same account is refused.
        $this->actingAs($user)->postJson('/api/v1/vendor/application', $this->form(['code' => '123456']))->assertStatus(409);
    }

    public function test_application_must_be_in_launch_city_and_phone_change_needs_code(): void
    {
        $user = $this->newVendorUser();
        $code = $this->actingAs($user)->postJson('/api/v1/vendor/application/phone-otp', ['phone' => '01012345678'])->json('dev_code');

        $this->actingAs($user)->postJson('/api/v1/vendor/application', $this->form([
            'code' => $code,
            'area_id' => Area::where('slug', 'test-cairo-out-of-market')->value('id'),
        ]))->assertStatus(422);

        $code = $this->actingAs($user)->postJson('/api/v1/vendor/application/phone-otp', ['phone' => '01012345678']);
        $this->travel(2)->minutes();
        $code = $this->actingAs($user)->postJson('/api/v1/vendor/application/phone-otp', ['phone' => '01012345678'])->json('dev_code');
        $this->actingAs($user)->postJson('/api/v1/vendor/application', $this->form(['code' => $code]))->assertCreated();

        $this->actingAs($user)->putJson('/api/v1/vendor/application', ['phone' => '01099999999'])->assertStatus(422);
    }

    public function test_sample_vendors_can_be_hidden_at_launch(): void
    {
        $admin = User::where('email', 'admin@farahna.test')->firstOrFail();
        $sample = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $this->assertTrue($sample->is_sample);

        $this->getJson('/api/v1/vendors/delta-lens-mansoura')->assertOk();

        config(['marketplace.hide_sample_vendors' => true]);
        $this->getJson('/api/v1/vendors/delta-lens-mansoura')->assertNotFound();

        $this->actingAs($admin)->patchJson('/api/v1/admin/vendors/'.$sample->id.'/sample', ['is_sample' => false])->assertOk();
        $this->getJson('/api/v1/vendors/delta-lens-mansoura')->assertOk();
    }
}
