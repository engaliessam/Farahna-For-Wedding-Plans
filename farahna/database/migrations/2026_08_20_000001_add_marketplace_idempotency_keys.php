<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('idempotency_key', 128)->nullable()->after('source');
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
            $table->unique(['user_id', 'idempotency_key'], 'inquiries_user_idempotency_unique');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('idempotency_key', 128)->nullable()->after('status');
            $table->unique(['booking_id', 'idempotency_key'], 'payments_booking_idempotency_unique');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['vendor_id', 'event_date', 'status', 'time_slot'], 'bookings_resource_lookup');
        });

        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->index(['payment_id', 'status'], 'payment_refunds_payment_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropIndex('payment_refunds_payment_status_index');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_resource_lookup');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_booking_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });

        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropUnique('inquiries_user_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });
    }
};
