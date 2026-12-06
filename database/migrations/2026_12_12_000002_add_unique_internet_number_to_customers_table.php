<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nomor internet kini unik **global** (kode mitra 3 digit + 8 digit angka),
     * bukan hanya unik per mitra. Index unik ini adalah pengaman terakhir di
     * level database bila ada dua permintaan membuat nomor yang sama bersamaan.
     */
    public function up(): void
    {
        if ($this->hasUniqueIndex()) {
            return;
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->unique('internet_number', 'customers_internet_number_unique');
        });
    }

    public function down(): void
    {
        if (! $this->hasUniqueIndex()) {
            return;
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_internet_number_unique');
        });
    }

    protected function hasUniqueIndex(): bool
    {
        foreach (Schema::getIndexes('customers') as $index) {
            if (($index['name'] ?? null) === 'customers_internet_number_unique') {
                return true;
            }
        }

        return false;
    }
};
