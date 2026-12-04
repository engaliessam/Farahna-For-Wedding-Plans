<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->morphs('subject');
            $table->string('action', 60);
            $table->string('from_status', 60)->nullable();
            $table->string('to_status', 60)->nullable();
            $table->string('reason', 1000)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
        });

        Schema::create('dispute_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_dispute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('storage_disk', 40);
            $table->string('storage_path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->enum('scan_status', ['pending', 'clean', 'rejected'])->default('pending');
            $table->timestamps();
            $table->index(['booking_dispute_id', 'created_at']);
            $table->unique(['booking_dispute_id', 'sha256']);
        });

        Schema::create('vendor_trial_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('granted_at');
            $table->unique(['vendor_id', 'subscription_plan_id']);
        });

        Schema::table('account_suspensions', function (Blueprint $table) {
            $table->timestamp('appeal_token_expires_at')->nullable()->after('appeal_token_hash');
            $table->timestamp('appeal_token_consumed_at')->nullable()->after('appeal_token_expires_at');
            $table->json('vendor_status_snapshot')->nullable()->after('appeal_token_consumed_at');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->index(['vendor_id', 'is_published', 'created_at'], 'reviews_public_latest_idx');
            $table->index(['is_published', 'created_at'], 'reviews_moderation_queue_idx');
        });
        Schema::table('review_eligibilities', function (Blueprint $table) {
            $table->index(['reviewer_id', 'eligible_at'], 'review_eligibility_feed_idx');
        });
        // Before moderation existed, `approved` was the database default. There
        // is no trustworthy approval event for those legacy rows, so upgrades
        // quarantine them for an explicit moderator decision.
        DB::table('media')->where('moderation_status', 'approved')->update([
            'moderation_status' => 'pending',
            'updated_at' => now(),
        ]);
        $this->setModerationDefault('pending');
        Schema::table('media', function (Blueprint $table) {
            $table->index(['moderation_status', 'created_at'], 'media_moderation_queue_idx');
            $table->index(
                ['mediable_type', 'mediable_id', 'moderation_status', 'sort_order'],
                'media_public_owner_order_idx'
            );
        });
        Schema::table('booking_disputes', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'disputes_status_queue_idx');
            $table->index(['reason', 'created_at'], 'disputes_reason_queue_idx');
        });
        Schema::table('promoted_listings', function (Blueprint $table) {
            $table->index(['placement', 'status', 'starts_at', 'ends_at'], 'promotions_placement_live_idx');
        });
    }

    public function down(): void
    {
        Schema::table('promoted_listings', fn (Blueprint $table) => $table->dropIndex('promotions_placement_live_idx'));
        Schema::table('booking_disputes', function (Blueprint $table) {
            $table->dropIndex('disputes_status_queue_idx');
            $table->dropIndex('disputes_reason_queue_idx');
        });
        $this->setModerationDefault('approved');
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex('media_moderation_queue_idx');
            $table->dropIndex('media_public_owner_order_idx');
        });
        Schema::table('review_eligibilities', fn (Blueprint $table) => $table->dropIndex('review_eligibility_feed_idx'));
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex('reviews_public_latest_idx');
            $table->dropIndex('reviews_moderation_queue_idx');
        });
        Schema::dropIfExists('vendor_trial_entitlements');
        Schema::dropIfExists('dispute_evidence');
        Schema::dropIfExists('moderation_actions');
        Schema::table('account_suspensions', function (Blueprint $table) {
            $table->dropColumn(['appeal_token_expires_at', 'appeal_token_consumed_at', 'vendor_status_snapshot']);
        });
    }

    /**
     * PostgreSQL cannot re-declare an enum (a CHECK constraint) through
     * ->change(); the allowed values are unchanged, so only the default moves.
     */
    private function setModerationDefault(string $default): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE media ALTER COLUMN moderation_status SET DEFAULT '{$default}'");

            return;
        }

        Schema::table('media', function (Blueprint $table) use ($default) {
            $table->enum('moderation_status', ['pending', 'approved', 'rejected'])->default($default)->change();
        });
    }
};
