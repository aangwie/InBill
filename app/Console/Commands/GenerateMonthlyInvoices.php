<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Billing\GenerationResult;
use App\Services\Billing\InvoiceGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Membuat tagihan bulanan untuk seluruh mitra.
 *
 * Dijalankan otomatis oleh scheduler setiap hari. Mitra hanya diproses bila
 * tanggal jatuh temponya (settings.billing_due_day) sama dengan hari ini —
 * default tanggal 1. Gunakan --force atau --month/--year untuk memaksa.
 */
class GenerateMonthlyInvoices extends Command
{
    protected $signature = 'invoices:generate
        {--month= : Bulan periode (1-12), default bulan berjalan}
        {--year= : Tahun periode, default tahun berjalan}
        {--tenant= : Slug atau ID mitra tertentu}
        {--force : Buat tanpa menunggu tanggal jatuh tempo}
        {--include-inactive : Ikut menagih pelanggan nonaktif}
        {--dry-run : Hitung saja, tidak menyimpan}';

    protected $description = 'Membuat tagihan bulanan otomatis berdasarkan tanggal jatuh tempo mitra';

    public function handle(InvoiceGenerator $generator): int
    {
        $date = now()->copy();

        $month = (int) ($this->option('month') ?: $date->month);
        $year = (int) ($this->option('year') ?: $date->year);

        if ($month < 1 || $month > 12) {
            $this->error('Bulan tidak valid: '.$month);

            return self::FAILURE;
        }

        $includeInactive = (bool) $this->option('include-inactive');
        $dryRun = (bool) $this->option('dry-run');

        $explicitPeriod = $this->option('month') !== null || $this->option('year') !== null;
        $onlyDueToday = ! $explicitPeriod && ! $this->option('force');

        $tenantOption = $this->option('tenant');

        if ($tenantOption !== null && $tenantOption !== '') {
            $tenant = Tenant::query()
                ->where('slug', $tenantOption)
                ->when(ctype_digit((string) $tenantOption), fn ($query) => $query->orWhere('id', (int) $tenantOption))
                ->first();

            if ($tenant === null) {
                $this->error('Mitra tidak ditemukan: '.$tenantOption);

                return self::FAILURE;
            }

            $result = $generator->forTenant($tenant, $year, $month, $includeInactive, $dryRun);

            $this->report($result, $tenant->name, $year, $month, $dryRun);

            return self::SUCCESS;
        }

        $result = $generator->forAllTenants($date, $onlyDueToday, $includeInactive, $dryRun);

        $this->report($result, $onlyDueToday ? 'mitra jatuh tempo hari ini' : 'semua mitra aktif', $year, $month, $dryRun);

        return self::SUCCESS;
    }

    protected function report(GenerationResult $result, string $scope, int $year, int $month, bool $dryRun): void
    {
        $period = Carbon::create($year, $month, 1)->translatedFormat('F Y');

        $this->newLine();
        $this->info(($dryRun ? '[DRY RUN] ' : '').'Periode '.$period.' — '.$scope);
        $this->table(
            ['Dibuat', 'Dilewati', 'Gagal', 'Total Tagihan', 'Termasuk Tunggakan'],
            [[
                $result->created,
                $result->skipped,
                $result->failed,
                'Rp '.number_format($result->totalAmount, 0, ',', '.'),
                'Rp '.number_format($result->arrearsAmount, 0, ',', '.'),
            ]]
        );

        foreach (array_slice($result->messages, 0, 20) as $message) {
            $this->warn('• '.$message);
        }

        $this->info($result->summary());
    }
}
