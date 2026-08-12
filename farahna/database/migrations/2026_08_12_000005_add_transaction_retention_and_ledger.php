<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_reveals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('channel', ['phone', 'whatsapp', 'email', 'all'])->default('all');
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('revealed_at');
            $table->timestamps();
            $table->index(['vendor_id', 'customer_id', 'revealed_at']);
        });

        Schema::create('financial_ledger_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_refund_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('type', ['payment', 'refund', 'payout', 'adjustment']);
            $table->string('idempotency_key', 160)->unique();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['booking_id', 'occurred_at']);
        });

        Schema::create('financial_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_ledger_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('account', ['platform_cash', 'platform_revenue', 'vendor_payable']);
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['vendor_id', 'account']);
        });

        Schema::create('booking_disputes', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('reason', ['service_scope', 'cancellation', 'vendor_no_show', 'customer_no_show', 'quality', 'payment', 'other']);
            $table->enum('status', ['open', 'under_review', 'resolved', 'rejected'])->default('open');
            $table->text('description');
            $table->json('evidence_media_ids')->nullable();
            $table->enum('resolution', ['refund_approved', 'payout_released', 'no_action'])->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['booking_id', 'status']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('amount_paid', 12, 2)->default(0)->after('deposit_amount');
            $table->decimal('amount_refunded', 12, 2)->default(0)->after('amount_paid');
            $table->json('cancellation_policy_snapshot')->nullable()->after('terms_snapshot');
            $table->timestamp('vendor_agreed_at')->nullable()->after('snapshot_hash');
            $table->timestamp('customer_agreed_at')->nullable()->after('vendor_agreed_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['amount_paid', 'amount_refunded', 'cancellation_policy_snapshot', 'vendor_agreed_at', 'customer_agreed_at']);
        });
        Schema::dropIfExists('booking_disputes');
        Schema::dropIfExists('financial_ledger_entries');
        Schema::dropIfExists('financial_ledger_transactions');
        Schema::dropIfExists('contact_reveals');
    }
};
