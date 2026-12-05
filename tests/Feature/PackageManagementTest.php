<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Package;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithMikroTik;
use Tests\TestCase;

/**
 * Manajemen Paket Internet (daftar harga) + penerapannya ke pelanggan.
 */
class PackageManagementTest extends TestCase
{
    use InteractsWithMikroTik, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{0: Tenant, 1: User}
     */
    protected function tenantWithAdmin(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        return [$tenant, $admin];
    }

    public function test_admin_can_open_the_package_menu(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        Package::factory()->forTenant($tenant)->create([
            'name' => 'Paket 10 Mbps',
            'mikrotik_profile' => '10M',
            'monthly_fee' => 150000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.packages.index'))
            ->assertOk()
            ->assertSee('Paket 10 Mbps')
            ->assertSee('Profil MikroTik')
            ->assertSee('Rp 150.000');
    }

    public function test_admin_can_create_a_package_with_price(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->post(route('admin.packages.store'), [
                'name' => 'Paket 50 Mbps',
                'code' => 'P50',
                'mikrotik_profile' => '50M',
                'speed' => '50 Mbps',
                'monthly_fee' => 350000,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.packages.index'));

        $package = Package::query()->where('name', 'Paket 50 Mbps')->firstOrFail();

        $this->assertSame($tenant->getKey(), $package->tenant_id);
        $this->assertEquals(350000, (float) $package->monthly_fee);
        $this->assertTrue($package->is_active);
    }

    public function test_package_name_must_be_unique_within_the_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        Package::factory()->forTenant($tenant)->create(['name' => 'Paket 10 Mbps']);

        $this->actingAs($admin)
            ->post(route('admin.packages.store'), [
                'name' => 'Paket 10 Mbps',
                'monthly_fee' => 100000,
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_same_package_name_is_allowed_across_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        Package::factory()->forTenant($tenantA)->create(['name' => 'Paket 10 Mbps']);

        [, $adminB] = $this->tenantWithAdmin();

        $this->actingAs($adminB)
            ->post(route('admin.packages.store'), [
                'name' => 'Paket 10 Mbps',
                'monthly_fee' => 125000,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            2,
            Package::query()->withoutTenantScope()->where('name', 'Paket 10 Mbps')->count()
        );
    }

    public function test_petugas_can_view_but_cannot_manage_packages(): void
    {
        [$tenant] = $this->tenantWithAdmin();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)->get(route('admin.packages.index'))->assertOk();
        $this->actingAs($petugas)->get(route('admin.packages.create'))->assertForbidden();
        $this->actingAs($petugas)
            ->post(route('admin.packages.store'), ['name' => 'X', 'monthly_fee' => 1])
            ->assertForbidden();
    }

    public function test_admin_only_sees_packages_of_their_own_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        Package::factory()->forTenant($tenant)->create(['name' => 'Paket Sendiri']);
        Package::factory()->forTenant(Tenant::factory()->create())->create(['name' => 'Paket Tetangga']);

        $this->actingAs($admin)
            ->get(route('admin.packages.index'))
            ->assertOk()
            ->assertSee('Paket Sendiri')
            ->assertDontSee('Paket Tetangga');
    }

    public function test_bulk_delete_detaches_customers_but_keeps_their_price(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $package = Package::factory()->forTenant($tenant)->create(['monthly_fee' => 150000]);
        $customer = Customer::factory()->forTenant($tenant)->create();
        $customer->applyPackage($package);

        $this->actingAs($admin)
            ->delete(route('admin.packages.bulk'), ['ids' => [$package->getKey()]])
            ->assertRedirect();

        $this->assertSoftDeleted('packages', ['id' => $package->getKey()]);
        $this->assertNull($customer->fresh()->package_id);
        $this->assertEquals(150000, (float) $customer->fresh()->monthly_fee);
    }

    public function test_bulk_apply_package_sets_name_and_price_on_selected_customers(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $package = Package::factory()->forTenant($tenant)->create([
            'name' => 'Paket 30 Mbps',
            'monthly_fee' => 275000,
        ]);

        $first = Customer::factory()->forTenant($tenant)->create(['monthly_fee' => 0]);
        $second = Customer::factory()->forTenant($tenant)->create(['monthly_fee' => 0]);
        $untouched = Customer::factory()->forTenant($tenant)->create(['monthly_fee' => 50000]);

        $this->actingAs($admin)
            ->post(route('admin.customers.apply-package'), [
                'ids' => [$first->getKey(), $second->getKey()],
                'package_id' => $package->getKey(),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        foreach ([$first, $second] as $customer) {
            $customer->refresh();

            $this->assertSame($package->getKey(), $customer->package_id);
            $this->assertSame('Paket 30 Mbps', $customer->package_name);
            $this->assertEquals(275000, (float) $customer->monthly_fee);
        }

        // Pelanggan yang tidak dicentang tidak berubah.
        $this->assertNull($untouched->fresh()->package_id);
        $this->assertEquals(50000, (float) $untouched->fresh()->monthly_fee);
    }

    public function test_bulk_apply_package_requires_selection(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $package = Package::factory()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->post(route('admin.customers.apply-package'), [
                'ids' => [],
                'package_id' => $package->getKey(),
            ])
            ->assertSessionHasErrors('ids');
    }

    public function test_bulk_apply_package_rejects_package_of_another_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create(['monthly_fee' => 0]);

        $foreignPackage = Package::factory()
            ->forTenant(Tenant::factory()->create())
            ->create(['monthly_fee' => 999000]);

        $this->actingAs($admin)
            ->post(route('admin.customers.apply-package'), [
                'ids' => [$customer->getKey()],
                'package_id' => $foreignPackage->getKey(),
            ])
            ->assertSessionHasErrors('package_id');

        $this->assertNull($customer->fresh()->package_id);
    }

    public function test_customer_form_applies_package_price_on_save(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $package = Package::factory()->forTenant($tenant)->create([
            'name' => 'Paket 20 Mbps',
            'monthly_fee' => 200000,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), [
                'internet_number' => 'paket-01',
                'name' => 'Pelanggan Paket',
                'status' => Customer::STATUS_ACTIVE,
                'mikrotik_service_type' => Customer::SERVICE_PPP,
                'package_id' => $package->getKey(),
                // Harga manual sengaja berbeda: paket harus menang.
                'monthly_fee' => 1000,
            ])
            ->assertSessionHasNoErrors();

        $customer = Customer::query()->where('internet_number', 'paket-01')->firstOrFail();

        $this->assertSame($package->getKey(), $customer->package_id);
        $this->assertSame('Paket 20 Mbps', $customer->package_name);
        $this->assertEquals(200000, (float) $customer->monthly_fee);
    }

    public function test_import_auto_matches_package_from_mikrotik_profile(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $router = Router::factory()->forTenant($tenant)->create();

        Package::factory()->forTenant($tenant)->create([
            'name' => 'Paket 10 Mbps',
            'mikrotik_profile' => '10M',
            'monthly_fee' => 150000,
        ]);

        $this->fakeMikroTik()->ppp = [
            ['.id' => '*1', 'name' => 'auto-01', 'profile' => '10M', 'comment' => 'Auto Satu'],
            ['.id' => '*2', 'name' => 'auto-02', 'profile' => '99M', 'comment' => 'Auto Dua'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.customers.import.confirm'), [
                'router_id' => $router->getKey(),
                'sources' => ['ppp'],
                'selected' => ['ppp:*1', 'ppp:*2'],
            ])
            ->assertRedirect(route('admin.customers.index'));

        $matched = Customer::query()->forTenant($tenant->getKey())->where('internet_number', 'auto-01')->firstOrFail();
        $unmatched = Customer::query()->forTenant($tenant->getKey())->where('internet_number', 'auto-02')->firstOrFail();

        $this->assertNotNull($matched->package_id);
        $this->assertSame('Paket 10 Mbps', $matched->package_name);
        $this->assertEquals(150000, (float) $matched->monthly_fee);

        // Profil tanpa paket: tersimpan tanpa harga, bukan gagal.
        $this->assertNull($unmatched->package_id);
        $this->assertEquals(0, (float) $unmatched->monthly_fee);
    }

    public function test_import_can_apply_a_default_package_to_all_selected_rows(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $router = Router::factory()->forTenant($tenant)->create();

        $package = Package::factory()->forTenant($tenant)->create([
            'name' => 'Paket Seragam',
            'mikrotik_profile' => null,
            'monthly_fee' => 175000,
        ]);

        $this->fakeMikroTik()->ppp = [
            ['.id' => '*1', 'name' => 'seragam-01', 'profile' => 'apa-saja', 'comment' => 'Satu'],
            ['.id' => '*2', 'name' => 'seragam-02', 'profile' => 'lain-lagi', 'comment' => 'Dua'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.customers.import.confirm'), [
                'router_id' => $router->getKey(),
                'sources' => ['ppp'],
                'selected' => ['ppp:*1', 'ppp:*2'],
                'package_id' => $package->getKey(),
            ])
            ->assertRedirect(route('admin.customers.index'));

        $customers = Customer::query()->forTenant($tenant->getKey())->get();

        $this->assertCount(2, $customers);

        foreach ($customers as $customer) {
            $this->assertSame($package->getKey(), $customer->package_id);
            $this->assertSame('Paket Seragam', $customer->package_name);
            $this->assertEquals(175000, (float) $customer->monthly_fee);
        }
    }

    public function test_import_rejects_package_of_another_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $router = Router::factory()->forTenant($tenant)->create();

        $foreignPackage = Package::factory()->forTenant(Tenant::factory()->create())->create();

        $this->fakeMikroTik()->ppp = [
            ['.id' => '*1', 'name' => 'asing-01', 'profile' => '10M', 'comment' => 'Asing'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.customers.import.confirm'), [
                'router_id' => $router->getKey(),
                'sources' => ['ppp'],
                'selected' => ['ppp:*1'],
                'package_id' => $foreignPackage->getKey(),
            ])
            ->assertSessionHasErrors('package_id');

        $this->assertSame(0, Customer::query()->withoutTenantScope()->count());
    }

    public function test_preview_shows_matched_package_and_price(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $router = Router::factory()->forTenant($tenant)->create();

        Package::factory()->forTenant($tenant)->create([
            'name' => 'Paket 20 Mbps',
            'mikrotik_profile' => '20M',
            'monthly_fee' => 200000,
        ]);

        $this->fakeMikroTik()->ppp = [
            ['.id' => '*1', 'name' => 'prev-01', 'profile' => '20M', 'comment' => 'Preview'],
        ];

        $response = $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
        ])->assertOk();

        $rows = $response->viewData('rows');

        $this->assertSame('Paket 20 Mbps', $rows[0]['package_match_name']);
        $this->assertEquals(200000, $rows[0]['package_match_fee']);
        $this->assertSame(1, $response->viewData('matchedCount'));
    }

    public function test_package_price_is_snapshot_on_customer(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $package = Package::factory()->forTenant($tenant)->create(['monthly_fee' => 150000]);
        $customer = Customer::factory()->forTenant($tenant)->create();
        $customer->applyPackage($package);

        // Harga paket dinaikkan; pelanggan yang sudah ada tidak ikut berubah
        // sampai paket diterapkan ulang (menghindari tagihan berubah diam-diam).
        $package->update(['monthly_fee' => 200000]);

        $this->assertEquals(150000, (float) $customer->fresh()->monthly_fee);

        $customer->applyPackage($package->fresh());

        $this->assertEquals(200000, (float) $customer->fresh()->monthly_fee);
        $this->assertSame(1, DB::table('customers')->where('package_id', $package->getKey())->count());
    }
}
