<?php

namespace Database\Factories;

use App\Models\Settlement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Settlement>
 */
class SettlementFactory extends Factory
{
    protected $model = Settlement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $period = now();

        return [
            'tenant_id' => Tenant::factory(),
            'claim_number' => sprintf(
                'CLM/%s/MTR-999/%s',
                $period->format('Ym'),
                fake()->unique()->numerify('####')
            ),
            'period_month' => (int) $period->month,
            'period_year' => (int) $period->year,
            'claimed_amount' => 150000,
            'payment_count' => 1,
            'status' => Settlement::STATUS_SUBMITTED,
            'requested_at' => now(),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->getKey()]);
    }

    public function period(int $year, int $month): static
    {
        return $this->state(fn (): array => [
            'period_year' => $year,
            'period_month' => $month,
        ]);
    }

    public function requestedBy(User $user): static
    {
        return $this->state(fn (): array => ['requested_by' => $user->getKey()]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => Settlement::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => Settlement::STATUS_PAID,
            'reviewed_at' => now(),
            'paid_at' => now(),
            'transfer_reference' => 'TRF-'.fake()->numerify('######'),
        ]);
    }

    public function rejected(string $reason = 'Nominal tidak sesuai mutasi'): static
    {
        return $this->state(fn (): array => [
            'status' => Settlement::STATUS_REJECTED,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }
}
