<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_admin_sees_their_tenant_dashboard(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Netindo RT/RW Net']);
        $admin = User::factory()->admin()->forTenant($tenant)->create(['name' => 'Admin Netindo']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Netindo RT/RW Net')
            ->assertSee('Sinkronisasi MikroTik')
            ->assertSee('Total Pemasukan')
            ->assertSee('Tunggakan');
    }

    public function test_petugas_cannot_open_tenant_management(): void
    {
        $tenant = Tenant::factory()->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)
            ->get(route('admin.tenants.index'))
            ->assertForbidden();
    }

    public function test_admin_cannot_open_tenant_management(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->get(route('admin.tenants.index'))
            ->assertForbidden();
    }

    public function test_superadmin_can_open_tenant_management(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        Tenant::factory()->create(['name' => 'Mitra Fiber ISP']);

        $this->actingAs($superadmin)
            ->get(route('admin.tenants.index'))
            ->assertOk()
            ->assertSee('Mitra Fiber ISP');
    }

    public function test_superadmin_dashboard_shows_platform_summary(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        Tenant::factory()->count(2)->create();

        $this->actingAs($superadmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Total Mitra')
            ->assertSee('Akses lintas mitra');
    }

    public function test_superadmin_role_is_synced_with_spatie(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->assertTrue($superadmin->hasRole(User::ROLE_SUPERADMIN));
        $this->assertTrue($superadmin->can('tenants.manage'));
    }

    public function test_admin_permissions_follow_the_seeded_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertTrue($admin->can('invoices.manage'));
        $this->assertFalse($admin->can('tenants.manage'));
    }

    public function test_petugas_has_limited_permissions(): void
    {
        $petugas = User::factory()->petugas()->create();

        $this->assertTrue($petugas->can('payments.manage'));
        $this->assertFalse($petugas->can('users.manage'));
    }
}
