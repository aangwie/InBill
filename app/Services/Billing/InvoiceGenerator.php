<?php

namespace App\Services\Billing;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mesin pembuat tagihan bulanan.
 *
 * Aturan utama:
 *  1. Hanya pelanggan aktif & terisolir yang ditagih (nonaktif/berhenti dilewati).
 *  2. Satu pelanggan hanya punya satu tagihan per periode (dijaga unique index).
 *  3. Tunggakan periode sebelumnya ikut dijumlahkan ke `arrears_amount` dan
 *     invoice lama ditandai `carried_into_invoice_id` agar tidak dihitung dua kali.
 *  4. Tanggal jatuh tempo mengikuti `settings.billing_due_day` milik mitra.
 */
class InvoiceGenerator
{
    public function __construct(protected TenantContext $context) {}

    /**
     * Buat tagihan untuk seluruh mitra aktif.
     *
     * @param  bool  $onlyDueToday  hanya mitra yang tanggal jatuhnya hari ini
     */
    public function forAllTenants(
        ?Carbon $date = null,
        bool $onlyDueToday = true,
        bool $includeInactive = false,
        bool $dryRun = false,
    ): GenerationResult {
        $date = ($date ?? now())->copy();
        $result = new GenerationResult;

        Tenant::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(50, function ($tenants) use (&$result, $date, $onlyDueToday, $includeInactive, $dryRun): void {
                foreach ($tenants as $tenant) {
                    if ($onlyDueToday && ! $tenant->shouldGenerateInvoicesOn($date)) {
                        continue;
                    }

                    $result = $result->merge(
                        $this->forTenant($tenant, (int) $date->year, (int) $date->month, $includeInactive, $dryRun)
                    );
                }
            });

        return $result;
    }

    /**
     * Buat tagihan satu mitra untuk periode tertentu.
     */
    public function forTenant(
        Tenant $tenant,
        int $year,
        int $month,
        bool $includeInactive = false,
        bool $dryRun = false,
    ): GenerationResult {
        return $this->context->run($tenant, function () use ($tenant, $year, $month, $includeInactive, $dryRun): GenerationResult {
            $dueDate = $tenant->billingDueDateFor($year, $month);

            $statuses = [Customer::STATUS_ACTIVE, Customer::STATUS_ISOLATED];

            if ($includeInactive) {
                $statuses[] = Customer::STATUS_INACTIVE;
            }

            $customers = Customer::query()
                ->whereIn('status', $statuses)
                ->where('monthly_fee', '>', 0)
                ->orderBy('id')
                ->get();

            // Pelanggan yang sudah punya tagihan pada periode ini dilewati.
            $existing = Invoice::query()
                ->period($year, $month)
                ->pluck('customer_id')
                ->flip();

            // Tunggakan periode sebelumnya yang belum diserap ke tagihan lain.
            $arrears = Invoice::query()
                ->selectRaw('customer_id, SUM(total_amount - paid_amount) as outstanding')
                ->outstanding()
                ->beforePeriod($year, $month)
                ->groupBy('customer_id')
                ->pluck('outstanding', 'customer_id');

            $sequence = Invoice::nextSequence($tenant, $year, $month);

            $created = 0;
            $skipped = 0;
            $failed = 0;
            $totalAmount = 0.0;
            $arrearsTotal = 0.0;
            $messages = [];

            foreach ($customers as $customer) {
                if ($existing->has($customer->getKey())) {
                    $skipped++;

                    continue;
                }

                $base = round((float) $customer->monthly_fee, 2);
                $arrearsAmount = round((float) ($arrears[$customer->getKey()] ?? 0), 2);

                if ($dryRun) {
                    $created++;
                    $totalAmount += $base + $arrearsAmount;
                    $arrearsTotal += $arrearsAmount;

                    continue;
                }

                try {
                    $this->createInvoice($tenant, $customer, $year, $month, $dueDate, $base, $arrearsAmount, $sequence++);

                    $created++;
                    $totalAmount += $base + $arrearsAmount;
                    $arrearsTotal += $arrearsAmount;
                } catch (Throwable $e) {
                    $failed++;
                    $messages[] = sprintf(
                        '%s (%s) gagal ditagih: %s',
                        $customer->name,
                        $customer->internet_number,
                        $e->getMessage()
                    );
                }
            }

            return new GenerationResult($created, $skipped, $failed, $totalAmount, $arrearsTotal, $messages);
        });
    }

    /**
     * Simpan satu invoice beserta penyerapan tunggakan lamanya.
     */
    protected function createInvoice(
        Tenant $tenant,
        Customer $customer,
        int $year,
        int $month,
        Carbon $dueDate,
        float $base,
        float $arrearsAmount,
        int $sequence,
    ): Invoice {
        return DB::transaction(function () use ($tenant, $customer, $year, $month, $dueDate, $base, $arrearsAmount, $sequence): Invoice {
            $invoice = Invoice::query()->create([
                'tenant_id' => $tenant->getKey(),
                'customer_id' => $customer->getKey(),
                'invoice_number' => Invoice::formatNumber($tenant, $year, $month, $sequence),
                'period_month' => $month,
                'period_year' => $year,
                'base_amount' => $base,
                'arrears_amount' => $arrearsAmount,
                'status' => Invoice::STATUS_UNPAID,
                'due_date' => $dueDate->toDateString(),
                'issued_at' => now(),
            ]);

            if ($arrearsAmount > 0) {
                // Tunggakan lama kini "berpindah" ke invoice ini sehingga
                // tidak lagi dihitung sebagai tunggakan terpisah.
                Invoice::query()
                    ->where('customer_id', $customer->getKey())
                    ->outstanding()
                    ->beforePeriod($year, $month)
                    ->update(['carried_into_invoice_id' => $invoice->getKey()]);
            }

            return $invoice;
        });
    }
}
