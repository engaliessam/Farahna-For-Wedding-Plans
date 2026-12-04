<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A trial belongs to the vendor, not to an individual paid plan. Keep the
        // oldest historical grant when upgrading a database that allowed one
        // trial per plan, then enforce the invariant in the database.
        DB::table('vendor_trial_entitlements')
            ->select('vendor_id')
            ->groupBy('vendor_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('vendor_id')
            ->each(function ($vendorId): void {
                $keep = DB::table('vendor_trial_entitlements')
                    ->where('vendor_id', $vendorId)
                    ->oldest('id')
                    ->value('id');

                DB::table('vendor_trial_entitlements')
                    ->where('vendor_id', $vendorId)
                    ->where('id', '!=', $keep)
                    ->delete();
            });

        // A vendor that already received paid-plan entitlements must not become
        // newly trial-eligible merely because it predates this entitlement log.
        DB::table('vendor_subscriptions')
            ->where('price_snapshot', '>', 0)
            ->select('vendor_id')
            ->distinct()
            ->pluck('vendor_id')
            ->each(function ($vendorId): void {
                if (DB::table('vendor_trial_entitlements')->where('vendor_id', $vendorId)->exists()) {
                    return;
                }
                $subscription = DB::table('vendor_subscriptions')
                    ->where('vendor_id', $vendorId)
                    ->where('price_snapshot', '>', 0)
                    ->oldest('id')
                    ->first();
                if ($subscription) {
                    DB::table('vendor_trial_entitlements')->insert([
                        'vendor_id' => $vendorId,
                        'subscription_plan_id' => $subscription->subscription_plan_id,
                        'vendor_subscription_id' => $subscription->id,
                        'granted_at' => $subscription->starts_at,
                    ]);
                }
            });

        // MySQL may use the old composite unique index to support the vendor_id
        // foreign key. Give that constraint a dedicated index before removing
        // the composite index, and perform each constraint change separately so
        // Laravel cannot reorder the generated ALTER statements.
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->index('vendor_id', 'vendor_trial_entitlements_vendor_idx');
        });
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->dropForeign(['subscription_plan_id']);
        });
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->dropUnique('vendor_trial_entitlements_vendor_id_subscription_plan_id_unique');
        });
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->foreign('subscription_plan_id')->references('id')->on('subscription_plans')->restrictOnDelete();
            $table->unique('vendor_id', 'vendor_trial_entitlements_vendor_unique');
        });

        Schema::create('subscription_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 128);
            $table->enum('kind', ['activation', 'change', 'renewal'])->default('activation');
            $table->enum('status', ['pending', 'processing', 'settled', 'failed', 'cancelled'])->default('pending');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('plan_code_snapshot', 40);
            $table->decimal('monthly_price_snapshot', 10, 2);
            $table->decimal('commission_rate_snapshot', 5, 2);
            $table->unsignedSmallInteger('promotion_credits_snapshot')->default(0);
            $table->unsignedSmallInteger('media_limit_snapshot')->default(12);
            $table->json('features_snapshot')->nullable();
            $table->string('provider', 30)->default('pending');
            $table->string('provider_ref', 120)->nullable();
            $table->string('provider_transaction_id', 120)->nullable();
            $table->json('provider_payload')->nullable();
            $table->string('failure_reason', 1000)->nullable();
            $table->timestamp('checkout_started_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['vendor_id', 'idempotency_key'], 'subscription_orders_vendor_idempotency_unique');
            $table->unique(['provider', 'provider_ref'], 'subscription_orders_provider_ref_unique');
            $table->index(['vendor_id', 'status', 'created_at']);
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('number', 80)->unique();
            $table->foreignId('subscription_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('status', ['open', 'paid', 'failed', 'void'])->default('open');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->timestamp('issued_at');
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('provider', 30)->default('pending');
            $table->string('provider_ref', 120)->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status', 'due_at']);
        });

        Schema::create('promotion_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 128);
            $table->enum('funding_type', ['plan_credit', 'payment']);
            $table->enum('status', [
                'reserved', 'pending_payment', 'processing', 'settled', 'submitted',
                'consumed', 'released', 'refund_pending', 'failed', 'cancelled',
            ])->default('pending_payment');
            $table->enum('placement', ['search', 'category', 'homepage'])->default('search');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedTinyInteger('days');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('provider', 30)->default('pending');
            $table->string('provider_ref', 120)->nullable();
            $table->string('provider_transaction_id', 120)->nullable();
            $table->json('provider_payload')->nullable();
            $table->string('failure_reason', 1000)->nullable();
            $table->timestamp('checkout_started_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['vendor_id', 'idempotency_key'], 'promotion_orders_vendor_idempotency_unique');
            $table->unique(['provider', 'provider_ref'], 'promotion_orders_provider_ref_unique');
            $table->index(['vendor_id', 'status', 'created_at']);
        });

        Schema::table('promoted_listings', function (Blueprint $table) {
            $table->foreignId('promotion_order_id')->nullable()->after('vendor_subscription_id')
                ->unique()->constrained('promotion_orders')->restrictOnDelete();
        });

        Schema::create('billing_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('provider_event_id', 160);
            $table->string('event_type', 80)->nullable();
            $table->string('order_type', 30)->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->char('payload_hash', 64);
            $table->boolean('signature_valid')->default(false);
            $table->json('payload');
            $table->enum('status', ['received', 'processed', 'failed', 'ignored'])->default('received');
            $table->string('failure_reason', 1000)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_event_id'], 'billing_webhook_events_provider_event_unique');
            $table->index(['status', 'created_at']);
        });

        Schema::table('vendor_subscriptions', function (Blueprint $table) {
            $table->boolean('cancel_at_period_end')->default(false)->after('auto_renew');
            $table->timestamp('last_payment_failed_at')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['cancel_at_period_end', 'last_payment_failed_at']);
        });
        Schema::dropIfExists('billing_webhook_events');
        Schema::table('promoted_listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_order_id');
        });
        Schema::dropIfExists('promotion_orders');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscription_orders');

        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->dropForeign(['subscription_plan_id']);
        });
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->dropUnique('vendor_trial_entitlements_vendor_unique');
            $table->unique(['vendor_id', 'subscription_plan_id']);
        });
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->foreign('subscription_plan_id')->references('id')->on('subscription_plans')->cascadeOnDelete();
        });
        Schema::table('vendor_trial_entitlements', function (Blueprint $table) {
            $table->dropIndex('vendor_trial_entitlements_vendor_idx');
        });
    }
};
