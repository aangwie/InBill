<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsWithMikroTik;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
    use InteractsWithMikroTik, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Router}
     */
    protected function tenantWithAdmin(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create();

        Sanctum::actingAs($admin);

        return [$tenant, $admin, $router];
    }

    public function test_api_lists_only_customers_of_the_authenticated_tenant(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $otherTenant = Tenant::factory()->create();
        Customer::factory()->forTenant($tenant)->create(['internet_number' => 'milik-saya']);
        Customer::factory()->forTenant($otherTenant)->create(['internet_number' => 'milik-orang']);

        $this->getJson('/api/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.internet_number', 'milik-saya')
            ->assertJsonPath('data.0.mikrotik_service_label', 'PPP (PPPoE)');
    }

    public function test_api_import_preview_returns_duplicate_flags(): void
    {
        [$tenant, , $router] = $this->tenantWithAdmin();

        Customer::factory()->forTenant($tenant)->create(['internet_number' => 'budi01']);

        $this->fakeMikroTik()->ppp = [
            ['.id' => '*1', 'name' => 'budi01', 'profile' => '10M', 'comment' => 'Budi Santoso 081234567890'],
            ['.id' => '*2', 'name' => 'siti02', 'profile' => '20M', 'comment' => 'Siti Aminah 081298765432'],
        ];

        $this->postJson('/api/customers/import/preview', [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
        ])
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.selectable', 1)
            ->assertJsonPath('summary.duplicates', 1)
            ->assertJsonPath('data.0.internet_number', 'budi01')
            ->assertJsonPath('data.0.is_duplicate', true)
            ->assertJsonPath('data.0.is_selectable', false)
            ->assertJsonPath('data.1.is_selectable', true);
    }

    public function test_api_import_creates_only_the_selected_rows(): void
    {
        [$tenant, , $router] = $this->tenantWithAdmin();

        $this->fakeMikroTik()->ppp = [
            ['.id' => '*1', 'name' => 'budi01', 'profile' => '10M', 'comment' => 'Budi 081234567890'],
            ['.id' => '*2', 'name' => 'siti02', 'profile' => '20M', 'comment' => 'Siti 081298765432'],
        ];

        $this->postJson('/api/customers/import', [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
            'selected' => ['ppp:*2'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.skipped', 0);

        $this->assertSame(1, Customer::query()->forTenant($tenant->getKey())->count());
        $this->assertSame(
            'siti02',
            Customer::query()->forTenant($tenant->getKey())->value('internet_number')
        );
    }

    public function test_api_import_reports_unreachable_router_with_502(): void
    {
        [, , $router] = $this->tenantWithAdmin();

        $fake = $this->fakeMikroTik();
        $fake->failWith = 'no route to host';

        $this->postJson('/api/customers/import/preview', [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
        ])
            ->assertStatus(502)
            ->assertJsonPath('code', 'mikrotik_unreachable');
    }

    public function test_api_import_is_forbidden_for_petugas(): void
    {
        $tenant = Tenant::factory()->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create();

        Sanctum::actingAs($petugas);

        $this->postJson('/api/customers/import/preview', [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
        ])->assertForbidden();
    }

    public function test_api_creates_customer_and_rejects_duplicate_number(): void
    {
        [$tenant, , $router] = $this->tenantWithAdmin();

        $payload = [
            'internet_number' => 'baru01',
            'name' => 'Pelanggan Baru',
            'whatsapp' => '0812 3456 7890',
            'status' => Customer::STATUS_ACTIVE,
            'mikrotik_service_type' => Customer::SERVICE_PPP,
            'router_id' => $router->getKey(),
        ];

        $this->postJson('/api/customers', $payload)
            ->assertCreated()
            ->assertJsonPath('data.internet_number', 'baru01')
            ->assertJsonPath('data.whatsapp', '081234567890')
            ->assertJsonPath('data.router.id', $router->getKey());

        $this->postJson('/api/customers', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('internet_number');

        $this->assertSame(1, Customer::query()->forTenant($tenant->getKey())->count());
    }

    public function test_api_router_index_returns_only_tenant_routers(): void
    {
        [$tenant, , $router] = $this->tenantWithAdmin();

        $router->update(['name' => 'Router Sendiri']);
        Router::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'Router Tetangga']);

        $this->getJson('/api/routers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Router Sendiri')
            ->assertJsonMissingPath('data.0.password');
    }
}
