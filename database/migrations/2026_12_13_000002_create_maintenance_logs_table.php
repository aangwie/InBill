<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat eksekusi menu Pemeliharaan (pull GitHub, migrasi, clear cache,
     * symlink) beserta keluaran terminalnya.
     *
     * Disimpan di database agar hasilnya tetap terlihat setelah halaman
     * dimuat ulang — bukan hanya pada satu request.
     */
    public function up(): void
    {
        Schema::create('maintenance_logs', function (Blueprint $table) {
            $table->id();

            // pull | migrate | cache | symlink
            $table->string('action', 40);

            // Perintah yang dijalankan, mis. "php artisan migrate --force".
            $table->string('command', 255);

            // success | failed
            $table->string('status', 20);

            $table->longText('output')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);

            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_logs');
    }
};
