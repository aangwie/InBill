<?php

namespace Database\Factories;

use App\Models\Package;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Package>
 */
class PackageFactory extends Factory
{
    protected $model = Package::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $speed = fake()->randomElement(['10 Mbps', '20 Mbps', '30 Mbps', '50 Mbps', '100 Mbps']);

        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'Paket '.$speed,
            'code' => Str::upper(Str::slug($speed, '')),
            'mikrotik_profile' => str_replace(' ', '', $speed),
            'speed' => $speed,
            'monthly_fee' => fake()->randomElement([150000, 200000, 275000, 350000, 500000]),
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->getKey()]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function withProfile(string $profile): static
    {
        return $this->state(fn (): array => ['mikrotik_profile' => $profile]);
    }

    public function priced(float $fee): static
    {
        return $this->state(fn (): array => ['monthly_fee' => $fee]);
    }
}
