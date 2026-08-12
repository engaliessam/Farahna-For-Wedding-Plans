<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('commission_rate', 5, 2)->default(3.00);
            $table->decimal('roi_threshold', 12, 2);
            $table->enum('roi_basis', ['attributed_revenue', 'marketing_spend_recovered'])->default('attributed_revenue');
            $table->decimal('cumulative_revenue', 14, 2)->default(0);
            $table->boolean('roi_reached')->default(false);
            $table->timestamp('roi_reached_at')->nullable();
            $table->boolean('billing_active')->default(false);
            $table->date('effective_from')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_agreements');
    }
};
