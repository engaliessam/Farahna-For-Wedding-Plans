<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique(['conversation_id', 'client_id']);
            $table->unique(['conversation_id', 'sender_id', 'client_id'], 'messages_sender_client_unique');
            $table->index('created_at', 'messages_retention_idx');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->index(['last_message_at', 'id'], 'conversations_inbox_order_idx');
        });
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->index(['user_id', 'left_at', 'conversation_id'], 'conversation_participant_inbox_idx');
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'notifications_inbox_idx');
            $table->index('created_at', 'notifications_retention_idx');
        });
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->index(['assignee_id', 'status', 'updated_at'], 'support_staff_queue_idx');
        });
        Schema::table('contact_reveals', function (Blueprint $table) {
            $table->index(['customer_id', 'channel', 'revealed_at'], 'contact_reveals_customer_channel_idx');
            $table->index('revealed_at', 'contact_reveals_retention_idx');
        });
        Schema::table('audit_events', function (Blueprint $table) {
            $table->index(['actor_id', 'created_at'], 'audit_events_actor_time_idx');
            $table->index('created_at', 'audit_events_retention_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            $table->dropIndex('audit_events_actor_time_idx');
            $table->dropIndex('audit_events_retention_idx');
        });
        Schema::table('contact_reveals', function (Blueprint $table) {
            $table->dropIndex('contact_reveals_customer_channel_idx');
            $table->dropIndex('contact_reveals_retention_idx');
        });
        Schema::table('support_tickets', fn (Blueprint $table) => $table->dropIndex('support_staff_queue_idx'));
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_inbox_idx');
            $table->dropIndex('notifications_retention_idx');
        });
        Schema::table('conversation_participants', fn (Blueprint $table) => $table->dropIndex('conversation_participant_inbox_idx'));
        Schema::table('conversations', fn (Blueprint $table) => $table->dropIndex('conversations_inbox_order_idx'));
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique('messages_sender_client_unique');
            $table->dropIndex('messages_retention_idx');
            $table->unique(['conversation_id', 'client_id']);
        });
    }
};
