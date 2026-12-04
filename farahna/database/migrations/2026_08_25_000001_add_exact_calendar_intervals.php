<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> */
    private array $defaults = [
        'daytime' => ['10:00:00', '16:00:00'],
        'evening' => ['17:00:00', '23:00:00'],
        'full_day' => ['00:00:00', '23:59:59'],
    ];

    public function up(): void
    {
        Schema::table('quote_versions', function (Blueprint $table) {
            $table->time('starts_at')->nullable()->after('time_slot');
            $table->time('ends_at')->nullable()->after('starts_at');
        });
        Schema::table('availability_holds', function (Blueprint $table) {
            $table->time('starts_at')->nullable()->after('time_slot');
            $table->time('ends_at')->nullable()->after('starts_at');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->time('starts_at')->nullable()->after('time_slot');
            $table->time('ends_at')->nullable()->after('starts_at');
        });

        foreach ($this->defaults as $timeSlot => [$startsAt, $endsAt]) {
            foreach (['availability_slots', 'vendor_appointments', 'quote_versions', 'availability_holds', 'bookings'] as $table) {
                DB::table($table)->where('time_slot', $timeSlot)->whereNull('starts_at')->update(['starts_at' => $startsAt]);
                DB::table($table)->where('time_slot', $timeSlot)->whereNull('ends_at')->update(['ends_at' => $endsAt]);
            }
        }

        Schema::table('availability_slots', function (Blueprint $table) {
            $table->dropUnique(['vendor_id', 'date', 'time_slot']);
            $table->unique(
                ['vendor_id', 'date', 'time_slot', 'starts_at', 'ends_at'],
                'availability_vendor_date_interval_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('availability_slots', function (Blueprint $table) {
            $table->dropUnique('availability_vendor_date_interval_unique');
            $table->unique(['vendor_id', 'date', 'time_slot']);
        });
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at']));
        Schema::table('availability_holds', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at']));
        Schema::table('quote_versions', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at']));
    }
};
