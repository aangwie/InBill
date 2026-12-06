<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Sesi WhatsApp milik satu mitra (dipakai admin mitra tersebut).
     * Setiap mitra memakai `session_key` sendiri sehingga sesi antar mitra
     * terpisah dan tidak saling memengaruhi.
     */
    public function up(): void
    {
        Schema::create('whatsapp_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            $table->string('session_key', 64);      // unik di gateway, mis. "mitra-1"
            $table->string('status', 20)->default('disconnected');

            $table->text('qr_string')->nullable();  // payload QR (bukan gambar)
            $table->timestamp('qr_expires_at')->nullable();

            $table->string('phone_number', 32)->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->text('last_error')->nullable();

            // Notifikasi otomatis
            $table->boolean('notify_on_paid')->default(true);
            $table->boolean('notify_on_unpaid')->default(false);

            // Template pesan; placeholder: {nama} {nomor} {periode} {nominal}
            // {mitra} {jatuh_tempo} {status}
            $table->text('paid_template')->nullable();
            $table->text('unpaid_template')->nullable();

            $table->timestamps();

            $table->unique('tenant_id');
            $table->unique('session_key');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_sessions');
    }
};
