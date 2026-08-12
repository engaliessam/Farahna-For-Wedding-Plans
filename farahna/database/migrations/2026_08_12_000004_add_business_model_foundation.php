<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 80);
            $table->decimal('monthly_price', 10, 2)->default(0);
            $table->decimal('commission_rate', 5, 2);
            $table->unsignedSmallInteger('promotion_credits')->default(0);
            $table->unsignedSmallInteger('media_limit')->default(12);
            $table->boolean('analytics_enabled')->default(false);
            $table->boolean('priority_support')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('features')->nullable();
            $table->timestamps();
        });

        Schema::create('vendor_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['trialing', 'active', 'past_due', 'cancelled', 'expired'])->default('active');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->string('provider', 30)->default('manual');
            $table->string('provider_ref', 120)->nullable();
            $table->unsignedSmallInteger('promotion_credits_remaining')->default(0);
            $table->decimal('price_snapshot', 10, 2);
            $table->decimal('commission_rate_snapshot', 5, 2);
            $table->timestamps();
            $table->index(['vendor_id', 'status', 'ends_at']);
        });

        Schema::create('promoted_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('placement', ['search', 'category', 'homepage'])->default('search');
            $table->enum('status', ['pending', 'active', 'paused', 'completed', 'rejected'])->default('pending');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->decimal('total_price', 10, 2)->default(0);
            $table->boolean('used_plan_credit')->default(false);
            $table->string('label', 40)->default('Sponsored');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'starts_at', 'ends_at']);
            $table->index(['vendor_id', 'status']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('platform_fee_amount', 12, 2)->default(0)->after('commission_amount');
            $table->decimal('vendor_payout_amount', 12, 2)->default(0)->after('platform_fee_amount');
            $table->enum('protection_status', ['awaiting_payment', 'protected', 'released', 'refunded', 'disputed'])
                ->default('awaiting_payment')->after('payment_status');
            $table->timestamp('payout_available_at')->nullable()->after('protection_status');
            $table->timestamp('payout_released_at')->nullable()->after('payout_available_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['platform_fee_amount', 'vendor_payout_amount', 'protection_status', 'payout_available_at', 'payout_released_at']);
        });
        Schema::dropIfExists('promoted_listings');
        Schema::dropIfExists('vendor_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
