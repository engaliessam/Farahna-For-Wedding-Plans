<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->decimal('base_price', 12, 2)->nullable();
            $table->enum('price_type', ['fixed', 'per_person', 'per_hour', 'per_session', 'starting_at', 'rent', 'buy'])->default('fixed');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->boolean('is_addon')->default(false);
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('vendor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
