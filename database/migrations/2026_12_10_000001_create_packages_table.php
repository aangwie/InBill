<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Paket internet = daftar harga yang dikelola admin mitra. Harga paket
     * dipakai sebagai `monthly_fee` pelanggan saat paket diterapkan, sehingga
     * tagihan bulanan otomatis mengikuti harga yang benar.
     */
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            $table->string('name', 100);
            $table->string('code', 32)->nullable();

            /*
             * Nama profile pada RouterOS (/ppp/secret profile atau
             * /ip/hotspot/user profile). Dipakai untuk mencocokkan paket secara
             * otomatis saat impor pelanggan dari MikroTik.
             */
            $table->string('mikrotik_profile', 100)->nullable();

            $table->string('speed', 50)->nullable();
            $table->decimal('monthly_fee', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'name']);
            $table->index(['tenant_id', 'is_active']);
            $table->index(['tenant_id', 'mikrotik_profile']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
