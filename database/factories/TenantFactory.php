<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Net',
            'type' => fake()->randomElement(array_keys(Tenant::TYPES)),
            'owner_name' => fake()->name(),
            'phone' => fake()->numerify('08##########'),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->address(),
            'subscription_plan' => fake()->randomElement(['free', 'basic', 'pro']),
            'customer_quota' => fake()->randomElement([50, 100, 250, 500]),
            'is_active' => true,
            'settings' => [
                'billing_due_day' => fake()->numberBetween(1, 28),
                'currency' => 'IDR',
            ],
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function onTrial(): static
    {
        return $this->state(fn (): array => ['trial_ends_at' => now()->addDays(14)]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['subscription_ends_at' => now()->subDay()]);
    }
}
