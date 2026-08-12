<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('event_type', ['wedding', 'engagement', 'henna', 'katb_ktab', 'other'])->default('wedding');
            $table->date('event_date')->nullable();
            $table->enum('time_slot', ['daytime', 'evening', 'full_day', 'flexible'])->default('flexible');
            $table->unsignedInteger('guest_count')->nullable();
            $table->decimal('budget_min', 12, 2)->nullable();
            $table->decimal('budget_max', 12, 2)->nullable();
            $table->text('message')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->enum('status', ['new', 'contacted', 'quoted', 'accepted', 'declined', 'converted', 'closed'])->default('new');
            $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('source', ['web', 'mobile', 'referral', 'campaign'])->default('web');
            $table->timestamps();
            $table->index('vendor_id');
            $table->index('user_id');
            $table->index('status');
            $table->index('event_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
