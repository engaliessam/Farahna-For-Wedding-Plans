<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('total_area_sqm')->nullable();
            $table->unsignedInteger('indoor_area_sqm')->nullable();
            $table->unsignedInteger('outdoor_area_sqm')->nullable();
            $table->unsignedInteger('seated_capacity');
            $table->unsignedInteger('standing_capacity')->nullable();
            $table->unsignedInteger('min_capacity')->nullable();
            $table->enum('setting_type', ['beachfront', 'garden', 'indoor_ballroom', 'rooftop', 'nile_view', 'desert', 'hotel', 'poolside']);
            $table->boolean('has_indoor')->default(true);
            $table->boolean('has_outdoor')->default(false);
            $table->boolean('daytime_available')->default(true);
            $table->boolean('evening_available')->default(true);
            $table->enum('availability_status', ['available', 'limited', 'booked'])->default('available');
            $table->unsignedInteger('chairs_count')->nullable();
            $table->unsignedInteger('tables_count')->nullable();
            $table->string('furniture_style', 120)->nullable();
            // JSON is portable across PostgreSQL, MySQL and SQLite and allows the
            // lighting catalogue to evolve without a schema change.
            $table->json('lighting_options')->nullable();
            $table->boolean('has_stage')->default(false);
            $table->boolean('has_sound_system')->default(false);
            $table->boolean('has_bridal_suite')->default(false);
            $table->boolean('air_conditioned')->default(true);
            $table->boolean('generator_backup')->default(false);
            $table->unsignedInteger('parking_capacity')->nullable();
            $table->boolean('valet_parking')->default(false);
            $table->enum('catering_type', ['in_house', 'external_allowed', 'both'])->default('in_house');
            $table->boolean('serves_alcohol')->default(false);
            $table->timestamps();
            $table->index('setting_type');
            $table->index('seated_capacity');
            $table->index('availability_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venues');
    }
};
