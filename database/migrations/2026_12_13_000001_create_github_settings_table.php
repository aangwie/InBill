<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kredensial GitHub untuk menarik (pull) kode ke hosting.
     *
     * Hanya Super Admin yang boleh mengisi. Token disimpan **terenkripsi**
     * (cast `encrypted` pada model) dan tidak pernah ditampilkan kembali.
     */
    public function up(): void
    {
        Schema::create('github_settings', function (Blueprint $table) {
            $table->id();

            // Personal Access Token (format: github_pat_xxxxxxxxxxxx).
            $table->text('token')->nullable();

            // Repositori tujuan, mis. "aangwie/InBill".
            $table->string('repository', 150)->nullable();
            $table->string('branch', 100)->default('main');

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('last_pulled_at')->nullable();
            $table->string('last_pull_status', 20)->nullable();
            $table->text('last_pull_message')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('github_settings');
    }
};
