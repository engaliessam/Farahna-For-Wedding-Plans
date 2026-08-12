<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('auth_version')->default(1);
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['draft', 'sent', 'accepted', 'expired', 'withdrawn'])->default('draft');
            $table->unsignedInteger('latest_version')->default(0);
            $table->timestamps();
            $table->unique('inquiry_id');
            $table->index(['vendor_id', 'status']);
        });

        Schema::create('quote_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('event_date');
            $table->enum('time_slot', ['daytime', 'evening', 'full_day']);
            $table->unsignedInteger('guest_count')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->decimal('deposit_amount', 12, 2);
            $table->char('currency', 3)->default('EGP');
            $table->json('terms_snapshot');
            $table->char('payload_hash', 64);
            $table->timestamp('valid_until');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['quote_id', 'version']);
            $table->unique('payload_hash');
        });

        Schema::create('availability_holds', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('quote_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->date('event_date');
            $table->enum('time_slot', ['daytime', 'evening', 'full_day']);
            $table->enum('status', ['active', 'converted', 'released', 'expired'])->default('active');
            $table->timestamp('expires_at');
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->unique('quote_version_id');
            $table->index(['vendor_id', 'event_date', 'time_slot', 'status'], 'holds_resource_lookup');
            $table->index(['status', 'expires_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('quote_version_id')->nullable()->after('inquiry_id')->constrained()->restrictOnDelete();
            $table->foreignId('availability_hold_id')->nullable()->after('quote_version_id')->constrained()->restrictOnDelete();
            $table->json('terms_snapshot')->nullable();
            $table->char('snapshot_hash', 64)->nullable();
            $table->unique('quote_version_id');
            $table->unique('availability_hold_id');
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('provider_event_id', 160);
            $table->string('payload_hash', 64);
            $table->boolean('signature_valid')->default(false);
            $table->json('payload');
            $table->enum('status', ['received', 'processed', 'ignored', 'failed'])->default('received');
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_event_id']);
            $table->index(['provider', 'status']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_transaction_id', 160)->nullable()->unique();
            $table->unsignedBigInteger('amount_minor')->nullable();
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('provider_ref', 160)->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->enum('status', ['pending', 'succeeded', 'failed'])->default('pending');
            $table->json('meta')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('review_eligibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->timestamp('eligible_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'reviewer_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('review_eligibility_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique('review_eligibility_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX payments_provider_ref_unique_not_null ON payments (provider, provider_ref) WHERE provider_ref IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->dropConstrainedForeignId('review_eligibility_id'));
        Schema::dropIfExists('review_eligibilities');
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_webhook_events');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['provider_transaction_id', 'amount_minor']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('availability_hold_id');
            $table->dropConstrainedForeignId('quote_version_id');
            $table->dropColumn(['terms_snapshot', 'snapshot_hash']);
        });
        Schema::dropIfExists('availability_holds');
        Schema::dropIfExists('quote_versions');
        Schema::dropIfExists('quotes');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('auth_version'));
    }
};
