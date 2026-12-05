<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menautkan pembayaran gateway ke klaim agar satu pembayaran tidak dapat
     * diklaim dua kali (double claim).
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('settlement_id')
                ->nullable()
                ->after('status')
                ->constrained('settlements')
                ->nullOnDelete();

            $table->index(['tenant_id', 'settlement_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['settlement_id']);
            $table->dropIndex(['tenant_id', 'settlement_id']);
            $table->dropColumn('settlement_id');
        });
    }
};
