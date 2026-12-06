<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Satu gateway WhatsApp melayani banyak sesi (satu sesi per mitra).
     * Base URL hanya diatur Super Admin; admin mitra hanya melakukan scan.
     */
    public function up(): void
    {
        Schema::create('whatsapp_platform_settings', function (Blueprint $table) {
            $table->id();

            $table->string('base_url')->nullable();
            $table->text('api_key')->nullable();       // terenkripsi
            $table->string('webhook_token')->nullable();
            $table->string('default_country_code', 8)->default('62');
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('timeout')->default(15);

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
        Schema::dropIfExists('whatsapp_platform_settings');
    }
};
