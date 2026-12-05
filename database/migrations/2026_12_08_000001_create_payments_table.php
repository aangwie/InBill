<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();

            $table->string('payment_number', 64);

            // cash | manual_transfer | payment_gateway
            $table->string('method', 24);
            // qris | va_bca | va_bni | ... (hanya untuk payment_gateway)
            $table->string('channel', 32)->nullable();
            // midtrans | xendit (hanya untuk payment_gateway)
            $table->string('provider', 24)->nullable();

            $table->decimal('amount', 12, 2)->default(0);

            // pending | paid | failed | expired | refunded
            $table->string('status', 20)->default('pending');

            // Bukti transfer manual (disimpan pada disk privat).
            $table->string('proof_path')->nullable();

            // Petugas / Admin yang mencatat pembayaran manual.
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            // Data gateway.
            $table->string('external_id', 100)->nullable();      // order id ke gateway
            $table->string('external_reference', 100)->nullable(); // id transaksi gateway
            $table->string('va_number', 64)->nullable();
            $table->text('qr_string')->nullable();
            $table->text('payment_url')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->text('notes')->nullable();
            $table->json('gateway_payload')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'payment_number']);
            $table->unique(['tenant_id', 'external_id']);

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'method']);
            $table->index(['invoice_id', 'status']);
            $table->index(['tenant_id', 'paid_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
