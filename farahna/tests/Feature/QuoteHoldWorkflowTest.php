<?php

namespace Tests\Feature;

use App\Models\Inquiry;
use App\Models\Package;
use App\Models\User;
use App\Models\Vendor;
use App\Services\QuoteWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QuoteHoldWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_acceptance_snapshots_terms_and_prevents_a_competing_hold(): void
    {
        [$vendorOwner, $customer, $otherCustomer, $vendor, $package] = $this->marketplaceFixture();
        $workflow = app(QuoteWorkflow::class);
        $date = now()->addMonths(3)->toDateString();

        $firstInquiry = $this->inquiry($customer, $vendor, $package, $date);
        $firstVersion = $workflow->createVersion($firstInquiry, $vendorOwner, [
            'package_id' => $package->id, 'event_date' => $date, 'time_slot' => 'evening',
            'guest_count' => 150, 'total_amount' => 100000, 'deposit_amount' => 20000,
            'currency' => 'EGP', 'terms' => ['cancellation' => 'Deposit non-refundable'],
            'valid_until' => now()->addDays(2),
        ]);
        $booking = $workflow->accept($firstVersion, $customer);

        $package->update(['name' => 'Changed after acceptance', 'price' => 250000]);
        $this->assertSame('100000.00', $booking->total_amount);
        $this->assertSame('Deposit non-refundable', $booking->terms_snapshot['terms']['commercial_terms']['cancellation']);
        $this->assertSame('active', $booking->availabilityHold->status);

        $secondInquiry = $this->inquiry($otherCustomer, $vendor, $package, $date);
        $secondVersion = $workflow->createVersion($secondInquiry, $vendorOwner, [
            'package_id' => $package->id, 'event_date' => $date, 'time_slot' => 'evening',
            'guest_count' => 100, 'total_amount' => 90000, 'deposit_amount' => 18000,
            'currency' => 'EGP', 'valid_until' => now()->addDays(2),
        ]);

        $this->expectException(ValidationException::class);
        $workflow->accept($secondVersion, $otherCustomer);
    }

    private function marketplaceFixture(): array
    {
        $vendorOwner = User::create(['name' => 'Vendor', 'email' => 'vendor@example.com', 'role' => 'vendor']);
        $customer = User::create(['name' => 'Customer', 'email' => 'customer@example.com']);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com']);
        $governorate = DB::table('governorates')->insertGetId(['name_en' => 'Dakahlia', 'name_ar' => 'الدقهلية', 'slug' => 'dakahlia', 'created_at' => now(), 'updated_at' => now()]);
        $city = DB::table('cities')->insertGetId(['governorate_id' => $governorate, 'name_en' => 'Mansoura', 'name_ar' => 'المنصورة', 'slug' => 'mansoura', 'created_at' => now(), 'updated_at' => now()]);
        $area = DB::table('areas')->insertGetId(['city_id' => $city, 'name_en' => 'Mansoura', 'name_ar' => 'المنصورة', 'slug' => 'mansoura-center', 'created_at' => now(), 'updated_at' => now()]);
        $category = DB::table('vendor_categories')->insertGetId(['slug' => 'hall', 'name_en' => 'Venues', 'name_ar' => 'قاعات', 'created_at' => now(), 'updated_at' => now()]);
        $vendor = Vendor::create(['user_id' => $vendorOwner->id, 'category_id' => $category, 'area_id' => $area, 'business_name' => 'Test Venue', 'slug' => 'test-venue', 'status' => 'active']);
        $package = Package::create(['vendor_id' => $vendor->id, 'name' => 'Wedding Package', 'price' => 100000, 'currency' => 'EGP']);

        return [$vendorOwner, $customer, $other, $vendor, $package];
    }

    private function inquiry(User $customer, Vendor $vendor, Package $package, string $date): Inquiry
    {
        return Inquiry::create([
            'reference' => 'INQ-'.strtoupper(substr(md5($customer->id.$date), 0, 12)),
            'user_id' => $customer->id, 'vendor_id' => $vendor->id, 'package_id' => $package->id,
            'event_type' => 'wedding', 'event_date' => $date, 'time_slot' => 'evening', 'status' => 'new',
        ]);
    }
}
