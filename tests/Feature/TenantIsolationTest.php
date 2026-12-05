<?php

namespace Tests\Feature;

use App\Exceptions\TenantIsolationException;
use App\Http\Middleware\IdentifyTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_only_sees_users_of_their_own_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $adminA = User::factory()->admin()->forTenant($tenantA)->create(['name' => 'Admin Tenant A']);
        $petugasA = User::factory()->petugas()->forTenant($tenantA)->create(['name' => 'Petugas Tenant A']);
        $adminB = User::factory()->admin()->forTenant($tenantB)->create(['name' => 'Admin Tenant B']);

        $this->actingAs($adminA)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Admin Tenant A')
            ->assertSee('Petugas Tenant A')
            ->assertDontSee('Admin Tenant B');
    }

    public function test_global_scope_hides_records_owned_by_other_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $userB = User::factory()->forTenant($tenantB)->create();

        app(TenantContext::class)->set($tenantA);

        $this->assertNull(User::query()->find($userB->getKey()));
        $this->assertSame(0, User::query()->whereKey($userB->getKey())->count());
        $this->assertNotNull(User::withoutTenantScope()->find($userB->getKey()));
        $this->assertNotNull(User::query()->forTenant($tenantB)->find($userB->getKey()));
    }

    public function test_new_records_are_automatically_assigned_to_active_tenant(): void
    {
        $tenant = Tenant::factory()->create();

        app(TenantContext::class)->set($tenant);

        $user = User::factory()->create(['tenant_id' => null]);

        $this->assertSame($tenant->getKey(), $user->tenant_id);
        $this->assertTrue($user->belongsToTenant($tenant));
    }

    public function test_superadmin_sees_data_from_every_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $superadmin = User::factory()->superadmin()->create();
        User::factory()->forTenant($tenantA)->create(['name' => 'Petugas Alpha']);
        User::factory()->forTenant($tenantB)->create(['name' => 'Petugas Beta']);

        $this->actingAs($superadmin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Petugas Alpha')
            ->assertSee('Petugas Beta');
    }

    public function test_records_cannot_be_moved_to_another_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenantA)->create();

        app(TenantContext::class)->set($tenantA);

        $this->expectException(TenantIsolationException::class);

        $user->update(['tenant_id' => $tenantB->getKey()]);
    }

    public function test_tenant_middleware_runs_before_route_model_binding(): void
    {
        $priority = app('router')->middlewarePriority;

        $this->assertContains(IdentifyTenant::class, $priority);
        $this->assertContains(SubstituteBindings::class, $priority);
        $this->assertLessThan(
            array_search(SubstituteBindings::class, $priority, true),
            array_search(IdentifyTenant::class, $priority, true),
            'IdentifyTenant harus berjalan sebelum SubstituteBindings agar route model binding ikut ter-scope.'
        );
    }

    public function test_tenant_context_can_be_scoped_manually_for_jobs(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        User::factory()->forTenant($tenantA)->create();
        User::factory()->forTenant($tenantB)->create();

        $context = app(TenantContext::class);

        $count = $context->run($tenantA, fn (): int => User::query()->count());

        $this->assertSame(1, $count);
        $this->assertFalse($context->hasTenant());
    }
}
