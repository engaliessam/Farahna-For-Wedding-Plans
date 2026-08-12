<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('event_type', ['wedding', 'engagement', 'henna', 'katb_ktab', 'other'])->default('wedding');
            $table->date('event_date');
            $table->enum('time_slot', ['daytime', 'evening', 'full_day']);
            $table->unsignedInteger('guest_count')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->decimal('deposit_amount', 12, 2)->nullable();
            $table->char('currency', 3)->default('EGP');
            $table->enum('status', ['pending', 'confirmed', 'deposit_paid', 'completed', 'cancelled', 'refunded'])->default('pending');
            $table->enum('payment_status', ['unpaid', 'partial', 'paid', 'refunded'])->default('unpaid');
            $table->decimal('commission_rate', 5, 2)->default(3.00);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamps();
            $table->index('vendor_id');
            $table->index('user_id');
            $table->index('status');
            $table->index('event_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
