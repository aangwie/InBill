<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nomor internet = kode mitra 3 digit + 8 digit urutan.
     *
     * Migrasi ini:
     *  1. membuat tabel ledger `internet_numbers` (nomor yang pernah terbit
     *     tidak boleh dipakai ulang, termasuk setelah pelanggan dihapus);
     *  2. merapikan kode mitra lama (`MTR-001`) menjadi 3 digit (`001`);
     *  3. menomori ulang seluruh pelanggan (termasuk yang soft-delete) sesuai
     *     urutan id per mitra, lalu mencatatnya di ledger.
     *
     * `mikrotik_username` sengaja TIDAK diubah: nilai itu adalah username
     * sebenarnya di RouterOS, bukan nomor internet.
     */
    public function up(): void
    {
        Schema::create('internet_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 11)->unique();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->unsignedInteger('digits')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'digits']);
        });

        $this->normalizeTenantCodes();
        $this->renumberCustomers();
    }

    public function down(): void
    {
        Schema::dropIfExists('internet_numbers');
    }

    /**
     * Rapikan kode mitra menjadi 3 digit dan pastikan tetap unik.
     */
    protected function normalizeTenantCodes(): void
    {
        $tenants = DB::table('tenants')->orderBy('id')->get(['id', 'code']);

        $used = [];

        foreach ($tenants as $tenant) {
            $digits = preg_replace('/\D+/', '', (string) $tenant->code) ?? '';
            $code = $digits !== '' && strlen($digits) <= 3
                ? str_pad($digits, 3, '0', STR_PAD_LEFT)
                : null;

            if ($code === null || in_array($code, $used, true)) {
                $code = $this->nextFreeCode($used);
            }

            $used[] = $code;

            if ($code !== $tenant->code) {
                DB::table('tenants')->where('id', $tenant->id)->update(['code' => $code]);
            }
        }
    }

    /**
     * Nomori ulang pelanggan dan isi ledger.
     */
    protected function renumberCustomers(): void
    {
        $codes = DB::table('tenants')->pluck('code', 'id');

        $customers = DB::table('customers')
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->get(['id', 'tenant_id']);

        $sequence = [];
        $now = now();

        foreach ($customers as $customer) {
            $tenantId = (int) $customer->tenant_id;
            $code = (string) ($codes[$tenantId] ?? str_pad((string) $tenantId, 3, '0', STR_PAD_LEFT));

            $sequence[$tenantId] = ($sequence[$tenantId] ?? 0) + 1;
            $number = $code.str_pad((string) $sequence[$tenantId], 8, '0', STR_PAD_LEFT);

            DB::table('customers')->where('id', $customer->id)->update(['internet_number' => $number]);

            DB::table('internet_numbers')->insert([
                'number' => $number,
                'tenant_id' => $tenantId,
                'digits' => $sequence[$tenantId],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  list<string>  $used
     */
    protected function nextFreeCode(array $used): string
    {
        for ($sequence = 1; $sequence <= 999; $sequence++) {
            $code = str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);

            if (! in_array($code, $used, true)) {
                return $code;
            }
        }

        return '999';
    }
};
