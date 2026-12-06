<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Router;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'router_id' => null,
            // Nomor internet dibangkitkan otomatis oleh model: kode mitra
            // (3 digit) + 8 digit urutan. Jangan diisi di sini agar tidak
            // bentrok dengan aturan format tersebut.
            'name' => fake()->name(),
            'whatsapp' => '08'.fake()->numerify('##########'),
            'package_name' => fake()->randomElement(['10 Mbps', '20 Mbps', '50 Mbps']),
            'monthly_fee' => fake()->randomElement([150000, 200000, 300000]),
            'status' => Customer::STATUS_ACTIVE,
            'mikrotik_service_type' => Customer::SERVICE_PPP,
            'mikrotik_profile' => 'default',
            'ip_address' => fake()->ipv4(),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->getKey()]);
    }

    public function onRouter(Router $router): static
    {
        return $this->state(fn (): array => [
            'router_id' => $router->getKey(),
            'tenant_id' => $router->tenant_id,
        ]);
    }

    public function service(string $serviceType): static
    {
        return $this->state(fn (): array => ['mikrotik_service_type' => $serviceType]);
    }

    public function isolated(): static
    {
        return $this->state(fn (): array => ['status' => Customer::STATUS_ISOLATED]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => Customer::STATUS_INACTIVE]);
    }
}
