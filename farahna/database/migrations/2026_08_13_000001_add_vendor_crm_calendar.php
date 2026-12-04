<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('availability_slots', function (Blueprint $table) {
            $table->time('starts_at')->nullable()->after('time_slot');
            $table->time('ends_at')->nullable()->after('starts_at');
            $table->index(['vendor_id', 'date', 'status'], 'availability_vendor_date_status');
        });

        Schema::create('vendor_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('client_name', 120)->nullable();
            $table->string('client_phone', 30)->nullable();
            $table->date('date');
            $table->enum('time_slot', ['daytime', 'evening', 'full_day']);
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->enum('status', ['scheduled', 'completed', 'cancelled'])->default('scheduled');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vendor_id', 'date', 'status'], 'appointments_vendor_date_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_appointments');
        Schema::table('availability_slots', function (Blueprint $table) {
            $table->dropIndex('availability_vendor_date_status');
            $table->dropColumn(['starts_at', 'ends_at']);
        });
    }
};
