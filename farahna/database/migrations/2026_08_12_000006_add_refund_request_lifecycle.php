<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->uuid('request_key')->nullable()->unique();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('booking_dispute_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_dispute_id');
            $table->dropConstrainedForeignId('requested_by');
            $table->dropUnique(['request_key']);
            $table->dropColumn(['request_key', 'reason', 'failure_reason', 'requested_at']);
        });
    }
};
