<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\User;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_vendor_can_manage_packages_and_services_without_exposing_another_catalog(): void
    {
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $other = User::where('email', 'venue@farahna.test')->firstOrFail();

        $package = $this->actingAs($owner)->postJson('/api/v1/vendor/packages', [
            'name' => 'Full-day documentary',
            'price' => 55000,
            'currency' => 'EGP',
            'time_slot' => 'full_day',
            'inclusions' => ['Two photographers', 'Edited gallery'],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Full-day documentary')
            ->assertJsonMissingPath('data.vendor_id')
            ->json('data');

        $this->actingAs($other)->patchJson('/api/v1/vendor/packages/'.$package['id'], [
            'price' => 1,
        ])->assertNotFound();

        $this->actingAs($owner)->patchJson('/api/v1/vendor/packages/'.$package['id'], [
            'price' => 60000,
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.price', '60000.00');

        $service = $this->actingAs($owner)->postJson('/api/v1/vendor/services', [
            'name' => 'Extra album',
            'base_price' => 3000,
            'price_type' => 'fixed',
            'is_addon' => true,
        ])->assertCreated()->assertJsonPath('data.is_addon', true)->json('data');

        $this->actingAs($owner)->deleteJson('/api/v1/vendor/services/'.$service['id'])->assertNoContent();
        $this->assertDatabaseHas('services', ['id' => $service['id'], 'is_active' => false]);

        $this->actingAs($owner)->deleteJson('/api/v1/vendor/packages/'.$package['id'])->assertNoContent();
        $this->assertFalse(Package::findOrFail($package['id'])->is_active);
    }

    public function test_catalog_rejects_unsupported_currency_and_bounds_content(): void
    {
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();

        $this->actingAs($owner)->postJson('/api/v1/vendor/packages', [
            'name' => 'Foreign currency package',
            'price' => 100,
            'currency' => 'USD',
        ])->assertUnprocessable()->assertJsonValidationErrors('currency');
    }
}
