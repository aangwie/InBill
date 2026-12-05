<?php

namespace Database\Factories;

use App\Models\Router;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Router>
 */
class RouterFactory extends Factory
{
    protected $model = Router::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'Router '.fake()->city(),
            'host' => fake()->ipv4(),
            'api_port' => Router::DEFAULT_API_PORT,
            'username' => 'inbill',
            'password' => 'rahasia-router',
            'use_ssl' => false,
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

    public function ssl(): static
    {
        return $this->state(fn (): array => [
            'use_ssl' => true,
            'api_port' => Router::DEFAULT_API_SSL_PORT,
        ]);
    }
}
