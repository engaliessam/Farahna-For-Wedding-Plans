<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Flags demo listings so they can be hidden from the public site at launch
 * (HIDE_SAMPLE_VENDORS=true) without deleting them.
 *
 * Every vendor that exists before real sign-ups opened was added by hand or by
 * seed SQL, so those are marked as samples. Imported Google Places leads are
 * real businesses waiting to be claimed and stay unmarked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->boolean('is_sample')->default(false)->after('is_featured');
            $table->index('is_sample');
        });

        DB::table('vendors')->whereNull('source')->update(['is_sample' => true]);
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropIndex(['is_sample']);
            $table->dropColumn('is_sample');
        });
    }
};
