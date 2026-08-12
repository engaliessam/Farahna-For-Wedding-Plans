<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->decimal('booking_amount', 12, 2);
            $table->decimal('commission_rate', 5, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->boolean('is_billable')->default(false);
            $table->boolean('roi_applied')->default(false);
            $table->enum('status', ['pending', 'billable', 'invoiced', 'collected', 'waived'])->default('pending');
            $table->char('billing_month', 7)->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained('payout_invoices')->nullOnDelete();
            $table->timestamps();
            $table->index('vendor_id');
            $table->index('billing_month');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_records');
    }
};
