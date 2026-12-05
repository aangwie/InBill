<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Console\Command;

/**
 * Menandai tagihan yang sudah melewati tanggal jatuh tempo sebagai `overdue`.
 */
class MarkOverdueInvoices extends Command
{
    protected $signature = 'invoices:mark-overdue {--dry-run : Hitung saja, tidak menyimpan}';

    protected $description = 'Mengubah tagihan yang melewati jatuh tempo menjadi status overdue';

    public function handle(TenantContext $context): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $today = now()->startOfDay();

        $total = 0;

        Tenant::query()
            ->orderBy('id')
            ->chunkById(50, function ($tenants) use (&$total, $context, $dryRun, $today): void {
                foreach ($tenants as $tenant) {
                    $count = $context->run($tenant, function () use ($dryRun, $today): int {
                        $query = Invoice::query()
                            ->where('status', Invoice::STATUS_UNPAID)
                            ->whereDate('due_date', '<', $today->toDateString());

                        if ($dryRun) {
                            return $query->count();
                        }

                        return $query->update([
                            'status' => Invoice::STATUS_OVERDUE,
                            'overdue_at' => now(),
                            'updated_at' => now(),
                        ]);
                    });

                    if ($count > 0) {
                        $this->line(sprintf('  %-28s %d tagihan', $tenant->name, $count));
                    }

                    $total += $count;
                }
            });

        $this->info(sprintf(
            '%s %d tagihan menjadi overdue (jatuh tempo sebelum %s).',
            $dryRun ? '[DRY RUN] Akan menandai' : 'Ditandai',
            $total,
            $today->translatedFormat('d F Y')
        ));

        return self::SUCCESS;
    }
}
