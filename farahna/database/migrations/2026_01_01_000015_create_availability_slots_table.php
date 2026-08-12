<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->enum('time_slot', ['daytime', 'evening', 'full_day'])->default('full_day');
            $table->enum('status', ['available', 'held', 'booked', 'blocked'])->default('available');
            $table->decimal('price_override', 12, 2)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['vendor_id', 'date', 'time_slot']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_slots');
    }
};
