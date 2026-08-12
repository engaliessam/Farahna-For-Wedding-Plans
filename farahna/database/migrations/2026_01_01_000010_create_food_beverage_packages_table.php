<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_beverage_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->enum('type', ['buffet', 'plated', 'cocktail', 'soft_drinks_only', 'custom']);
            $table->decimal('price_per_person', 12, 2);
            $table->unsignedInteger('min_persons')->default(0);
            $table->text('menu_description')->nullable();
            $table->boolean('includes_soft_drinks')->default(true);
            $table->boolean('includes_service')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('venue_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_beverage_packages');
    }
};
