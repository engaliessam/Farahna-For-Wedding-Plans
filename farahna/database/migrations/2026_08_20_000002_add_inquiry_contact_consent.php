<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->timestamp('contact_consent_at')->nullable()->after('contact_phone');
            $table->string('contact_consent_version', 40)->nullable()->after('contact_consent_at');
            $table->string('contact_consent_purpose', 160)->nullable()->after('contact_consent_version');
        });
        Schema::table('users', fn (Blueprint $table) => $table->json('notification_preferences')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_preferences'));
        Schema::table('inquiries', fn (Blueprint $table) => $table->dropColumn([
            'contact_consent_at',
            'contact_consent_version',
            'contact_consent_purpose',
        ]));
    }
};
