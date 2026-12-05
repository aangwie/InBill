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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();

            // Nomor internet = username PPPoE / user hotspot / hostname-or-IP DHCP.
            // Unik per mitra, bukan global, agar dua mitra boleh punya nomor sama.
            $table->string('internet_number', 100);

            $table->string('name');
            $table->string('whatsapp', 32)->nullable();
            $table->string('package_name', 100)->nullable();
            $table->decimal('monthly_fee', 12, 2)->default(0);
            $table->string('status', 20)->default('active');

            // Sumber data di MikroTik: ppp | hotspot | dhcp
            $table->string('mikrotik_service_type', 20)->default('ppp');
            $table->string('mikrotik_username')->nullable();
            $table->string('mikrotik_profile')->nullable();
            $table->string('mikrotik_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('mac_address', 32)->nullable();

            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'internet_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'mikrotik_service_type']);
            $table->index(['router_id', 'mikrotik_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
