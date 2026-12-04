<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->string('type', 80);
            $table->string('dedupe_key', 64)->unique();
            // Payloads may contain contact details or one-time security codes. The
            // OutboxMessage encrypted cast stores ciphertext in this text column.
            $table->longText('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(8);
            $table->timestamp('available_at')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('leased_until')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at', 'id'], 'outbox_ready_idx');
            $table->index(['status', 'leased_until'], 'outbox_lease_idx');
            $table->index(['type', 'created_at'], 'outbox_type_time_idx');
        });

        $defaults = json_encode(config('communications.notification_preferences'), JSON_THROW_ON_ERROR);
        DB::table('users')->whereNull('notification_preferences')->update([
            'notification_preferences' => $defaults,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_messages');
    }
};
