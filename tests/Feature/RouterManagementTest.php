<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithMikroTik;
use Tests\TestCase;

class RouterManagementTest extends TestCase
{
    use InteractsWithMikroTik, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_create_router_with_encrypted_password(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)->post(route('admin.routers.store'), [
            'name' => 'Router Pusat',
            'host' => '10.10.10.1',
            'api_port' => 8728,
            'username' => 'inbill',
            'password' => 'SangatRahasia123',
            'is_active' => '1',
        ])->assertRedirect(route('admin.routers.index'));

        $router = Router::query()->where('name', 'Router Pusat')->firstOrFail();

        $this->assertSame($tenant->getKey(), $router->tenant_id);
        $this->assertSame('SangatRahasia123', $router->password);

        $raw = (string) DB::table('routers')->where('id', $router->getKey())->value('password');

        $this->assertNotSame('SangatRahasia123', $raw);
        $this->assertStringNotContainsString('SangatRahasia123', $raw);
    }

    public function test_router_password_is_hidden_when_serialized(): void
    {
        $router = Router::factory()->create(['password' => 'rahasia-api']);

        $this->assertArrayNotHasKey('password', $router->toArray());
    }

    public function test_router_name_must_be_unique_within_the_same_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        Router::factory()->forTenant($tenant)->create(['name' => 'Router Pusat']);

        $this->actingAs($admin)->post(route('admin.routers.store'), [
            'name' => 'Router Pusat',
            'host' => '10.0.0.2',
            'api_port' => 8728,
            'username' => 'inbill',
            'password' => 'rahasia',
        ])->assertSessionHasErrors('name');
    }

    public function test_same_router_name_is_allowed_across_different_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        Router::factory()->forTenant($tenantA)->create(['name' => 'Router Pusat']);

        $adminB = User::factory()->admin()->forTenant($tenantB)->create();

        $this->actingAs($adminB)->post(route('admin.routers.store'), [
            'name' => 'Router Pusat',
            'host' => '10.0.0.3',
            'api_port' => 8728,
            'username' => 'inbill',
            'password' => 'rahasia',
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            2,
            Router::query()->withoutTenantScope()->where('name', 'Router Pusat')->count()
        );
    }

    public function test_admin_cannot_see_routers_of_another_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        Router::factory()->forTenant($tenantB)->create(['name' => 'Router Tetangga']);
        $adminA = User::factory()->admin()->forTenant($tenantA)->create();

        $this->actingAs($adminA)
            ->get(route('admin.routers.index'))
            ->assertOk()
            ->assertDontSee('Router Tetangga');
    }

    public function test_petugas_cannot_manage_routers(): void
    {
        $tenant = Tenant::factory()->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)->get(route('admin.routers.index'))->assertForbidden();
        $this->actingAs($petugas)->get(route('admin.routers.create'))->assertForbidden();
    }

    public function test_test_connection_reports_success(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create();

        $fake = $this->fakeMikroTik();
        $fake->info['identity'] = 'MikroTik-Netindo';

        $this->actingAs($admin)
            ->post(route('admin.routers.test', $router))
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'MikroTik-Netindo'));

        $this->assertSame(Router::SYNC_SUCCESS, $router->fresh()->last_sync_status);
    }

    public function test_test_connection_reports_failure_without_leaking_the_password(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create(['password' => 'RahasiaSekali']);

        $fake = $this->fakeMikroTik();
        $fake->failWith = 'Connection refused';

        $this->actingAs($admin)
            ->post(route('admin.routers.test', $router))
            ->assertRedirect()
            ->assertSessionHasErrors('router');

        $router->refresh();

        $this->assertSame(Router::SYNC_FAILED, $router->last_sync_status);
        $this->assertStringNotContainsString('RahasiaSekali', (string) $router->last_sync_message);
    }

    public function test_update_without_password_keeps_the_stored_password(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create(['password' => 'PasswordLama']);

        $this->actingAs($admin)->put(route('admin.routers.update', $router), [
            'name' => $router->name,
            'host' => '10.99.99.99',
            'api_port' => 8729,
            'username' => 'inbill',
            'password' => '',
            'is_active' => '1',
        ])->assertRedirect(route('admin.routers.index'));

        $router->refresh();

        $this->assertSame('PasswordLama', $router->password);
        $this->assertSame('10.99.99.99', $router->host);
        $this->assertSame(8729, $router->api_port);
    }

    public function test_admin_cannot_edit_router_of_another_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $foreignRouter = Router::factory()->forTenant($tenantB)->create();
        $adminA = User::factory()->admin()->forTenant($tenantA)->create();

        $this->actingAs($adminA)
            ->get(route('admin.routers.edit', $foreignRouter))
            ->assertNotFound();
    }

    public function test_admin_can_open_router_forms(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create(['name' => 'Router Form']);

        $this->actingAs($admin)
            ->get(route('admin.routers.create'))
            ->assertOk()
            ->assertSee('Password API')
            ->assertSee('Gunakan API-SSL');

        $this->actingAs($admin)
            ->get(route('admin.routers.edit', $router))
            ->assertOk()
            ->assertSee('Router Form')
            ->assertSee('Kosongkan bila tidak diubah');
    }

    public function test_deleting_a_router_keeps_its_customers(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $router = Router::factory()->forTenant($tenant)->create();
        $customer = Customer::factory()->onRouter($router)->create();

        $this->actingAs($admin)
            ->delete(route('admin.routers.destroy', $router))
            ->assertRedirect(route('admin.routers.index'));

        $this->assertSoftDeleted('routers', ['id' => $router->getKey()]);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->getKey(),
            'router_id' => null,
        ]);
    }
}
