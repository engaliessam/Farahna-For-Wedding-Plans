<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->unsignedTinyInteger('tier_level')->default(1);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->enum('price_type', ['fixed', 'per_person', 'per_hour', 'starting_at'])->default('fixed');
            $table->char('currency', 3)->default('EGP');
            $table->unsignedInteger('capacity_included')->nullable();
            $table->decimal('duration_hours', 4, 1)->nullable();
            $table->enum('time_slot', ['daytime', 'evening', 'full_day', 'any'])->default('any');
            $table->enum('day_type', ['weekday', 'weekend', 'any'])->default('any');
            $table->json('inclusions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('vendor_id');
            $table->index('time_slot');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
