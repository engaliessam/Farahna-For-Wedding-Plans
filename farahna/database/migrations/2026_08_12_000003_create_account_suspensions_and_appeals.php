<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('suspended_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->char('appeal_token_hash', 64)->unique();
            $table->enum('status', ['active', 'lifted'])->default('active');
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
        Schema::create('suspension_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_suspension_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('decision_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique('account_suspension_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suspension_appeals');
        Schema::dropIfExists('account_suspensions');
    }
};
