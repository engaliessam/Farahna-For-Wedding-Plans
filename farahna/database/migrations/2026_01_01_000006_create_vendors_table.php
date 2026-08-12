<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('vendor_categories')->restrictOnDelete();
            $table->foreignId('area_id')->constrained()->restrictOnDelete();
            $table->string('business_name', 180);
            $table->string('slug', 200)->unique();
            $table->string('tagline', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('logo_url', 500)->nullable();
            $table->string('cover_image_url', 500)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('instagram', 120)->nullable();
            $table->smallInteger('established_year')->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->enum('status', ['pending', 'active', 'suspended', 'rejected'])->default('pending');
            $table->enum('verification_status', ['unverified', 'verified'])->default('unverified');
            $table->boolean('is_featured')->default(false);
            $table->decimal('min_price', 12, 2)->nullable();
            $table->decimal('max_price', 12, 2)->nullable();
            $table->char('currency', 3)->default('EGP');
            $table->decimal('avg_rating', 3, 2)->default(0);
            $table->unsignedInteger('reviews_count')->default(0);
            $table->unsignedTinyInteger('profile_completeness')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['category_id', 'status', 'area_id']);
            $table->index('is_featured');
            $table->index('avg_rating');
            if (DB::getDriverName() === 'mysql') {
                $table->fullText(['business_name', 'description']);
            }
            // NOTE: add generated POINT column + spatial index via raw statement (see README).
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE INDEX vendors_search_idx ON vendors USING GIN (to_tsvector('simple', coalesce(business_name, '') || ' ' || coalesce(description, '')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
    }
};
