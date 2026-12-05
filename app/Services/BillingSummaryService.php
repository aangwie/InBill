<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\Billing\ArrearsService;

/**
 * Ringkasan finansial satu mitra untuk kartu dashboard.
 *
 * Semua angka diambil dari tabel `invoices` yang dibuat oleh
 * App\Services\Billing\InvoiceGenerator, sehingga dashboard selalu
 * mencerminkan kondisi tagihan sebenarnya.
 */
class BillingSummaryService
{
    public function __construct(protected ArrearsService $arrears) {}

    /**
     * @return array<string, int|float|string|bool>
     */
    public function forTenant(Tenant $tenant): array
    {
        $tenantId = (int) $tenant->getKey();
        $year = (int) now()->year;
        $month = (int) now()->month;

        $periodInvoices = fn () => Invoice::query()->forTenant($tenantId)->period($year, $month);

        $revenue = (float) $periodInvoices()->paid()->sum('paid_amount');

        $due = (float) $periodInvoices()
            ->open()
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as outstanding')
            ->value('outstanding');

        $invoiceCount = $periodInvoices()->count();
        $paidCount = $periodInvoices()->paid()->count();

        return [
            'tenant_id' => $tenantId,
            'currency' => 'IDR',
            'period_label' => Invoice::MONTHS[$month].' '.$year,
            'revenue_this_month' => round($revenue, 2),
            'due_this_month' => round($due, 2),
            'arrears_total' => $this->arrears->totalForTenant($tenantId, $year, $month),
            'paid_customers' => $paidCount,
            'unpaid_customers' => $periodInvoices()->open()->count(),
            'overdue_customers' => Invoice::query()
                ->forTenant($tenantId)
                ->outstanding()
                ->where('status', Invoice::STATUS_OVERDUE)
                ->distinct()
                ->count('customer_id'),
            'invoices_this_month' => $invoiceCount,
            'collection_rate' => $invoiceCount > 0
                ? round(($paidCount / $invoiceCount) * 100, 1)
                : 0.0,
            'customers_total' => Customer::query()->forTenant($tenantId)->count(),
            'customers_active' => Customer::query()->forTenant($tenantId)->active()->count(),
            'isolated_customers' => Customer::query()
                ->forTenant($tenantId)
                ->where('status', Customer::STATUS_ISOLATED)
                ->count(),
            'is_estimated' => false,
        ];
    }

    /**
     * Format rupiah untuk ditampilkan pada Web Admin.
     */
    public function format(int|float $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}
