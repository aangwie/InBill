<?php

namespace App\Services\Billing;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Perhitungan tunggakan (akumulasi tagihan lama yang belum dibayar).
 *
 * Definisi yang dipakai di seluruh aplikasi:
 *
 *   tunggakan = Σ arrears_amount pada invoice terbuka periode berjalan
 *             + Σ sisa invoice terbuka dari periode SEBELUM periode berjalan
 *
 * Kenapa dibatasi periode berjalan pada komponen pertama: `arrears_amount`
 * sudah termasuk di dalam `total_amount`. Bila invoice tersebut periodenya
 * lebih lama dari periode acuan, seluruh `total_amount`-nya sudah dihitung
 * pada komponen kedua — menambahkan `arrears_amount` lagi akan menghitung
 * nominal yang sama dua kali.
 *
 * Invoice yang sudah diserap ke tagihan berikutnya (carried_into_invoice_id
 * tidak null) selalu dikecualikan.
 */
class ArrearsService
{
    /**
     * Total tunggakan satu mitra (seluruh pelanggan).
     */
    public function totalForTenant(int $tenantId, ?int $year = null, ?int $month = null): float
    {
        $year ??= (int) now()->year;
        $month ??= (int) now()->month;

        $carried = (float) Invoice::query()
            ->forTenant($tenantId)
            ->outstanding()
            ->fromPeriod($year, $month)
            ->where('arrears_amount', '>', 0)
            ->sum('arrears_amount');

        $prior = (float) Invoice::query()
            ->forTenant($tenantId)
            ->outstanding()
            ->beforePeriod($year, $month)
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as outstanding')
            ->value('outstanding');

        return round($carried + $prior, 2);
    }

    /**
     * Rincian tunggakan per pelanggan, diurutkan dari yang terbesar.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function reportForTenant(int $tenantId, ?int $year = null, ?int $month = null): Collection
    {
        $year ??= (int) now()->year;
        $month ??= (int) now()->month;

        $fromCarried = $this->sumByCustomer(
            Invoice::query()
                ->forTenant($tenantId)
                ->outstanding()
                ->fromPeriod($year, $month)
                ->where('arrears_amount', '>', 0),
            'SUM(arrears_amount) as amount'
        );

        $fromPrior = $this->sumByCustomer(
            Invoice::query()
                ->forTenant($tenantId)
                ->outstanding()
                ->beforePeriod($year, $month),
            'SUM(total_amount - paid_amount) as amount'
        );

        $customerIds = $fromCarried->keys()->merge($fromPrior->keys())->unique()->values();

        if ($customerIds->isEmpty()) {
            return collect();
        }

        $customers = Customer::query()
            ->forTenant($tenantId)
            ->whereIn('id', $customerIds)
            ->get()
            ->keyBy('id');

        return $customerIds
            ->map(function ($customerId) use ($customers, $fromCarried, $fromPrior): ?array {
                $customer = $customers->get($customerId);

                if ($customer === null) {
                    return null;
                }

                $amount = round(
                    (float) ($fromCarried[$customerId] ?? 0) + (float) ($fromPrior[$customerId] ?? 0),
                    2
                );

                if ($amount <= 0) {
                    return null;
                }

                return [
                    'customer' => $customer,
                    'customer_id' => $customer->getKey(),
                    'internet_number' => $customer->internet_number,
                    'name' => $customer->name,
                    'whatsapp' => $customer->whatsapp,
                    'amount' => $amount,
                ];
            })
            ->filter()
            ->sortByDesc('amount')
            ->values();
    }

    /**
     * Rincian tunggakan seluruh mitra (khusus Super Admin).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function reportForAllTenants(?int $year = null, ?int $month = null): Collection
    {
        return Tenant::query()
            ->orderBy('name')
            ->get()
            ->flatMap(function (Tenant $tenant) use ($year, $month): Collection {
                return $this->reportForTenant((int) $tenant->getKey(), $year, $month)
                    ->map(function (array $row) use ($tenant): array {
                        $row['tenant'] = $tenant;

                        return $row;
                    });
            })
            ->sortByDesc('amount')
            ->values();
    }

    /**
     * @return Collection<int, float>
     */
    protected function sumByCustomer(Builder $query, string $expression): Collection
    {
        return $query
            ->selectRaw('customer_id, '.$expression)
            ->groupBy('customer_id')
            ->pluck('amount', 'customer_id')
            ->map(fn ($amount): float => round((float) $amount, 2));
    }
}
