<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kredensial payment gateway adalah milik PLATFORM (Super Admin), bukan
     * per mitra: seluruh uang dari QRIS/VA masuk ke rekening Super Admin lalu
     * disalurkan ke admin mitra lewat mekanisme klaim (tabel settlements).
     */
    public function up(): void
    {
        Schema::create('payment_gateway_settings', function (Blueprint $table) {
            $table->id();

            // midtrans | xendit
            $table->string('provider', 24)->unique();
            $table->string('display_name', 64);

            // Kredensial disimpan terenkripsi (cast "encrypted").
            $table->text('server_key')->nullable();   // Midtrans
            $table->text('client_key')->nullable();   // Midtrans
            $table->text('secret_key')->nullable();   // Xendit
            $table->text('callback_token')->nullable(); // Xendit

            $table->boolean('is_production')->default(false);
            $table->boolean('is_active')->default(false); // satu yang dipakai platform

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status', 20)->nullable();
            $table->text('last_test_message')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_settings');
    }
};
