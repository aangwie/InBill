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
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();

            $table->string('invoice_number', 64);

            // Periode tagihan (1..12 / tahun berjalan).
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');

            // base_amount     : tagihan bulan berjalan (paket pelanggan)
            // arrears_amount  : tunggakan bulan-bulan sebelumnya
            // total_amount    : base + arrears (nominal yang harus dibayar)
            $table->decimal('base_amount', 12, 2)->default(0);
            $table->decimal('arrears_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);

            $table->string('status', 20)->default('unpaid');
            $table->date('due_date');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('overdue_at')->nullable();

            /*
             * Bila tunggakan lama sudah diserap ke tagihan baru, invoice lama
             * menunjuk ke invoice penyerapnya. Kolom ini mencegah tunggakan
             * yang sama terhitung dua kali pada laporan.
             */
            $table->foreignId('carried_into_invoice_id')
                ->nullable()
                ->constrained('invoices')
                ->nullOnDelete();

            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Satu pelanggan hanya boleh punya satu tagihan per periode.
            $table->unique(['customer_id', 'period_year', 'period_month']);

            $table->unique(['tenant_id', 'invoice_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'period_year', 'period_month']);
            $table->index(['tenant_id', 'due_date']);
            $table->index(['tenant_id', 'carried_into_invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
