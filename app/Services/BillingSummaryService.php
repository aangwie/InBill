<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Tenant;

/**
 * Ringkasan satu mitra untuk kartu dashboard.
 *
 * Data pelanggan sudah nyata (tabel customers). Nilai finansial masih 0 karena
 * modul tagihan/pembayaran belum dibuat — cukup ganti isi method ini dengan
 * agregasi invoice/payment tanpa mengubah controller maupun view.
 */
class BillingSummaryService
{
    /**
     * @return array<string, int|string|bool>
     */
    public function forTenant(Tenant $tenant): array
    {
        $tenantId = (int) $tenant->getKey();

        return [
            'tenant_id' => $tenantId,
            'currency' => 'IDR',
            'revenue_this_month' => 0,
            'due_this_month' => 0,
            'arrears_total' => 0,
            'paid_customers' => 0,
            'customers_total' => Customer::query()->forTenant($tenantId)->count(),
            'customers_active' => Customer::query()->forTenant($tenantId)->active()->count(),
            'isolated_customers' => Customer::query()
                ->forTenant($tenantId)
                ->where('status', Customer::STATUS_ISOLATED)
                ->count(),
            'is_estimated' => true,
        ];
    }

    /**
     * Format rupiah untuk ditampilkan pada Web Admin.
     */
    public function format(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
