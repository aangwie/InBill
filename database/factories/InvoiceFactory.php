<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $period = now();

        return [
            'tenant_id' => Tenant::factory(),
            'customer_id' => Customer::factory(),
            'invoice_number' => sprintf(
                'INV/%s/MTR-999/%s',
                $period->format('Ym'),
                fake()->unique()->numerify('####')
            ),
            'period_month' => (int) $period->month,
            'period_year' => (int) $period->year,
            'base_amount' => 150000,
            'arrears_amount' => 0,
            'status' => Invoice::STATUS_UNPAID,
            'due_date' => $period->copy()->startOfMonth()->toDateString(),
            'issued_at' => now(),
        ];
    }

    /**
     * Tempelkan invoice ke pelanggan (sekaligus menyamakan tenant-nya).
     */
    public function forCustomer(Customer $customer): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->getKey(),
        ]);
    }

    public function period(int $year, int $month): static
    {
        return $this->state(fn (): array => [
            'period_year' => $year,
            'period_month' => $month,
            'due_date' => now()->setDate($year, $month, 1)->toDateString(),
        ]);
    }

    public function withArrears(float $amount): static
    {
        return $this->state(fn (): array => ['arrears_amount' => $amount]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
            'paid_amount' => (float) ($attributes['base_amount'] ?? 150000)
                + (float) ($attributes['arrears_amount'] ?? 0),
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => [
            'status' => Invoice::STATUS_OVERDUE,
            'due_date' => now()->subMonth()->toDateString(),
            'overdue_at' => now(),
        ]);
    }
}
