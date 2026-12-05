<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Klaim (settlement) = tagihan Admin mitra kepada Super Admin atas dana
     * pembayaran GATEWAY yang sudah masuk ke rekening platform pada bulan
     * tertentu. Pembayaran manual (tunai/transfer) tidak pernah masuk klaim.
     */
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            $table->string('claim_number', 64);

            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');

            // Nominal yang diklaim = total pembayaran gateway lunas bulan itu.
            $table->decimal('claimed_amount', 12, 2)->default(0);
            $table->unsignedInteger('payment_count')->default(0);

            // submitted | approved | paid | rejected
            $table->string('status', 20)->default('submitted');

            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->string('transfer_reference', 100)->nullable();
            $table->string('proof_path')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'claim_number']);
            $table->index(['tenant_id', 'period_year', 'period_month']);
            $table->index(['tenant_id', 'status']);
            $table->index(['status', 'period_year', 'period_month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settlements');
    }
};
