<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\Billing\InvoiceGenerator;
use Illuminate\Database\Seeder;

/**
 * Membuat tagihan demo memakai engine asli (InvoiceGenerator) agar data
 * dashboard mencerminkan alur sesungguhnya:
 *
 *   1. Tagihan bulan lalu dibuat, sebagian dilunasi, sisanya menjadi tunggakan.
 *   2. Tagihan bulan berjalan dibuat dan otomatis membawa tunggakan tersebut.
 */
class DemoInvoiceSeeder extends Seeder
{
    public function run(InvoiceGenerator $generator): void
    {
        $netindo = Tenant::query()->where('slug', 'netindo-net')->first();

        if ($netindo === null) {
            return;
        }

        $previous = now()->subMonthNoOverflow();

        $generator->forTenant($netindo, (int) $previous->year, (int) $previous->month);

        // Dua dari tiga tagihan bulan lalu dilunasi, sisanya menunggak.
        Invoice::query()
            ->forTenant($netindo)
            ->period((int) $previous->year, (int) $previous->month)
            ->orderBy('id')
            ->get()
            ->each(function (Invoice $invoice, int $index): void {
                if ($index % 3 !== 0) {
                    $invoice->markPaid();
                } elseif ($invoice->due_date->isBefore(now()->startOfDay())) {
                    $invoice->markOverdue();
                }
            });

        // Periode berjalan: tunggakan di atas otomatis diakumulasikan.
        $generator->forTenant($netindo, (int) now()->year, (int) now()->month);

        // Sebagian tagihan periode berjalan dilunasi agar kartu dashboard terisi.
        Invoice::query()
            ->forTenant($netindo)
            ->period((int) now()->year, (int) now()->month)
            ->orderBy('id')
            ->get()
            ->each(function (Invoice $invoice, int $index): void {
                if ($index % 2 === 0) {
                    $invoice->markPaid();
                }
            });
    }
}
