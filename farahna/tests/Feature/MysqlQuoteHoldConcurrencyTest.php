<?php

namespace Tests\Feature;

use App\Models\AvailabilityHold;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\User;
use App\Models\Vendor;
use App\Services\QuoteWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MysqlQuoteHoldConcurrencyTest extends TestCase
{
    protected function tearDown(): void
    {
        try {
            if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true) && Schema::hasTable('vendors')) {
                $vendor = DB::table('vendors')->where('slug', 'mysql-race-venue')->first(['id', 'area_id', 'category_id']);

                if ($vendor) {
                    $cityId = DB::table('areas')->where('id', $vendor->area_id)->value('city_id');
                    $governorateId = $cityId ? DB::table('cities')->where('id', $cityId)->value('governorate_id') : null;
                    $quoteIds = DB::table('quotes')->where('vendor_id', $vendor->id)->pluck('id');

                    DB::table('commission_records')->where('vendor_id', $vendor->id)->delete();
                    DB::table('bookings')->where('vendor_id', $vendor->id)->delete();
                    DB::table('availability_holds')->where('vendor_id', $vendor->id)->delete();
                    DB::table('quote_versions')->whereIn('quote_id', $quoteIds)->delete();
                    DB::table('quotes')->whereIn('id', $quoteIds)->delete();
                    DB::table('inquiries')->where('vendor_id', $vendor->id)->delete();
                    DB::table('packages')->where('vendor_id', $vendor->id)->delete();
                    DB::table('vendors')->where('id', $vendor->id)->delete();
                    DB::table('vendor_categories')->where('id', $vendor->category_id)->delete();
                    DB::table('areas')->where('id', $vendor->area_id)->delete();
                    DB::table('cities')->where('id', $cityId)->delete();
                    DB::table('governorates')->where('id', $governorateId)->delete();
                    DB::table('users')->whereIn('email', [
                        'mysql-race-vendor@example.com',
                        'mysql-race-first@example.com',
                        'mysql-race-second@example.com',
                    ])->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_two_processes_competing_for_one_slot_create_exactly_one_hold_and_booking(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            $this->markTestSkipped('This race test requires PostgreSQL or MySQL row locks and runs in integration CI.');
        }

        [$vendorOwner, $firstCustomer, $secondCustomer, $vendor, $package] = $this->marketplaceFixture();
        $eventDate = now()->addMonths(4)->toDateString();
        $workflow = app(QuoteWorkflow::class);
        $firstVersion = $this->quote($workflow, $vendorOwner, $firstCustomer, $vendor, $package, $eventDate);
        $secondVersion = $this->quote($workflow, $vendorOwner, $secondCustomer, $vendor, $package, $eventDate);
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'farahna-hold-race-'.Str::uuid();
        $worker = base_path('tests/Support/accept_quote.php');
        $processes = [
            new Process([PHP_BINARY, $worker, (string) $firstVersion->id, (string) $firstCustomer->id, $barrier]),
            new Process([PHP_BINARY, $worker, (string) $secondVersion->id, (string) $secondCustomer->id, $barrier]),
        ];

        foreach ($processes as $process) {
            $process->setTimeout(30)->start();
        }

        file_put_contents($barrier, 'start');

        try {
            foreach ($processes as $process) {
                $process->wait();
            }
        } finally {
            if (file_exists($barrier)) {
                unlink($barrier);
            }
        }

        $successful = array_filter($processes, fn (Process $process) => $process->isSuccessful());
        $failed = array_filter($processes, fn (Process $process) => ! $process->isSuccessful());

        $this->assertCount(1, $successful, $this->processDiagnostics($processes));
        $this->assertCount(1, $failed, $this->processDiagnostics($processes));
        $this->assertStringContainsString('no longer available', reset($failed)->getErrorOutput());
        $this->assertSame(1, AvailabilityHold::where('vendor_id', $vendor->id)->where('status', 'active')->count());
        $this->assertSame(1, Booking::where('vendor_id', $vendor->id)->whereDate('event_date', $eventDate)->count());
    }

    private function marketplaceFixture(): array
    {
        $vendorOwner = User::create(['name' => 'Vendor', 'email' => 'mysql-race-vendor@example.com', 'role' => 'vendor']);
        $firstCustomer = User::create(['name' => 'First customer', 'email' => 'mysql-race-first@example.com']);
        $secondCustomer = User::create(['name' => 'Second customer', 'email' => 'mysql-race-second@example.com']);
        $governorate = DB::table('governorates')->insertGetId([
            'name_en' => 'Dakahlia', 'name_ar' => 'Dakahlia', 'slug' => 'mysql-race-dakahlia',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $city = DB::table('cities')->insertGetId([
            'governorate_id' => $governorate, 'name_en' => 'Mansoura', 'name_ar' => 'Mansoura',
            'slug' => 'mysql-race-mansoura', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $area = DB::table('areas')->insertGetId([
            'city_id' => $city, 'name_en' => 'Mansoura', 'name_ar' => 'Mansoura',
            'slug' => 'mysql-race-area', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $category = DB::table('vendor_categories')->insertGetId([
            'slug' => 'hall', 'name_en' => 'Venues', 'name_ar' => 'Venues',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $vendor = Vendor::create([
            'user_id' => $vendorOwner->id, 'category_id' => $category, 'area_id' => $area,
            'business_name' => 'MySQL Race Venue', 'slug' => 'mysql-race-venue', 'status' => 'active',
        ]);
        $package = Package::create([
            'vendor_id' => $vendor->id, 'name' => 'Wedding Package', 'price' => 100000, 'currency' => 'EGP',
        ]);

        return [$vendorOwner, $firstCustomer, $secondCustomer, $vendor, $package];
    }

    private function quote(
        QuoteWorkflow $workflow,
        User $vendorOwner,
        User $customer,
        Vendor $vendor,
        Package $package,
        string $eventDate,
    ) {
        $inquiry = Inquiry::create([
            'reference' => 'INQ-'.strtoupper(Str::random(12)),
            'user_id' => $customer->id, 'vendor_id' => $vendor->id, 'package_id' => $package->id,
            'event_type' => 'wedding', 'event_date' => $eventDate, 'time_slot' => 'evening', 'status' => 'new',
        ]);

        return $workflow->createVersion($inquiry, $vendorOwner, [
            'package_id' => $package->id, 'event_date' => $eventDate, 'time_slot' => 'evening',
            'guest_count' => 120, 'total_amount' => 100000, 'deposit_amount' => 20000,
            'currency' => 'EGP', 'valid_until' => now()->addDays(2),
        ]);
    }

    /** @param array<Process> $processes */
    private function processDiagnostics(array $processes): string
    {
        return collect($processes)->map(fn (Process $process, int $index) => sprintf(
            'worker %d: exit=%s stdout=%s stderr=%s',
            $index + 1,
            $process->getExitCode() ?? 'running',
            trim($process->getOutput()),
            trim($process->getErrorOutput()),
        ))->implode(PHP_EOL);
    }
}
