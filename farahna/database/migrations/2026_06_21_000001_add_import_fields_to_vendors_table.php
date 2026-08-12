<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supports importing vendor "lead" profiles (e.g. from Google Places) that
 * have no owner account yet. Adds provenance columns and makes user_id
 * nullable so a lead can exist until a real vendor claims it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            // Make the owner optional for unclaimed leads (drop + re-add the FK).
            $table->dropForeign(['user_id']);
            $table->foreignId('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();

            $table->string('source', 40)->nullable()->after('published_at');        // e.g. google_places
            $table->string('external_id', 191)->nullable()->unique()->after('source'); // provider place id
            $table->timestamp('scraped_at')->nullable()->after('external_id');
            $table->timestamp('claimed_at')->nullable()->after('scraped_at');         // set when a vendor claims the lead
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropColumn(['source', 'external_id', 'scraped_at', 'claimed_at']);

            $table->dropForeign(['user_id']);
            $table->foreignId('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
