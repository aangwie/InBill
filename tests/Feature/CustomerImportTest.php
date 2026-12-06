<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithCustomerNumbers;
use Tests\Support\InteractsWithMikroTik;
use Tests\TestCase;

class CustomerImportTest extends TestCase
{
    use InteractsWithCustomerNumbers, InteractsWithMikroTik, RefreshDatabase;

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

        return [$tenant, $admin, $router];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function pppFixtures(): array
    {
        return [
            [
                '.id' => '*1',
                'name' => 'budi01',
                'profile' => '10M',
                'remote-address' => '10.10.0.2',
                'comment' => 'Budi Santoso 081234567890',
            ],
            [
                '.id' => '*2',
                'name' => 'siti02',
                'profile' => '20M',
                'comment' => 'Siti Aminah 0812-9876-5432',
            ],
            [
                '.id' => '*3',
                'name' => 'tono03',
                'profile' => '10M',
                'comment' => 'Tono',
                'disabled' => 'true',
            ],
        ];
    }

    public function test_preview_marks_already_registered_numbers_as_duplicates(): void
    {
        [$tenant, $admin, $router] = $this->tenantWithAdmin();

        $this->customerWithUsername($tenant, 'budi01');

        $this->fakeMikroTik()->ppp = $this->pppFixtures();

        $response = $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
        ]);

        $response->assertOk();

        $rows = $response->viewData('rows');

        $this->assertCount(3, $rows);
        $this->assertTrue($rows[0]['is_duplicate']);
        $this->assertFalse($rows[0]['is_selectable']);
        $this->assertSame('Username MikroTik sudah terdaftar di sistem billing', $rows[0]['duplicate_reason']);
        $this->assertFalse($rows[1]['is_duplicate']);
        $this->assertTrue($rows[1]['is_selectable']);
    }

    public function test_preview_only_reads_the_checked_sources(): void
    {
        [, $admin, $router] = $this->tenantWithAdmin();

        $fake = $this->fakeMikroTik();
        $fake->ppp = $this->pppFixtures();
        $fake->hotspot = [
            ['.id' => '*A', 'name' => 'voucher01', 'profile' => 'hotspot-1d', 'comment' => 'Warga RW 5'],
        ];

        $response = $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => ['hotspot'],
        ]);

        $rows = $response->viewData('rows');

        $this->assertCount(1, $rows);
        $this->assertSame('hotspot', $rows[0]['service_type']);
        $this->assertSame('voucher01', $rows[0]['internet_number']);
    }

    public function test_dhcp_static_filter_excludes_dynamic_leases(): void
    {
        [, $admin, $router] = $this->tenantWithAdmin();

        $this->fakeMikroTik()->dhcp = [
            [
                '.id' => '*L1',
                'address' => '192.168.88.10',
                'mac-address' => 'AA:BB:CC:00:00:01',
                'host-name' => 'laptop-budi',
                'comment' => 'Budi 081234567890',
                'dynamic' => 'false',
            ],
            [
                '.id' => '*L2',
                'address' => '192.168.88.11',
                'mac-address' => 'AA:BB:CC:00:00:02',
                'host-name' => 'hp-tamu',
                'dynamic' => 'true',
            ],
            [
                '.id' => '*L3',
                'address' => '192.168.88.12',
                'host-name' => 'pc-kantor',
            ],
        ];

        $staticOnly = $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => ['dhcp'],
            'dhcp_static_only' => '1',
        ])->viewData('rows');

        $this->assertCount(2, $staticOnly);
        $this->assertSame(['laptop-budi', 'pc-kantor'], array_column($staticOnly, 'internet_number'));

        $all = $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => ['dhcp'],
            'dhcp_static_only' => '0',
        ])->viewData('rows');

        $this->assertCount(3, $all);
    }

    public function test_import_only_creates_the_selected_rows(): void
    {
        [$tenant, $admin, $router] = $this->tenantWithAdmin();

        $this->fakeMikroTik()->ppp = $this->pppFixtures();

        $this->actingAs($admin)->post(route('admin.customers.import.confirm'), [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
            'selected' => ['ppp:*1', 'ppp:*3'],
        ])->assertRedirect(route('admin.customers.index'));

        $numbers = Customer::query()->forTenant($tenant->getKey())
            ->pluck('mikrotik_username')->sort()->values()->all();

        $this->assertSame(['budi01', 'tono03'], $numbers);
    }

    public function test_import_maps_name_whatsapp_package_and_status(): void
    {
        [$tenant, $admin, $router] = $this->tenantWithAdmin();

        $this->fakeMikroTik()->ppp = $this->pppFixtures();

        $this->actingAs($admin)->post(route('admin.customers.import.confirm'), [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
            'selected' => ['ppp:*1', 'ppp:*2', 'ppp:*3'],
        ]);

        $budi = Customer::query()->forTenant($tenant->getKey())->where('mikrotik_username', 'budi01')->firstOrFail();

        $this->assertSame('Budi Santoso', $budi->name);
        $this->assertSame('081234567890', $budi->whatsapp);
        $this->assertSame('10M', $budi->package_name);
        $this->assertSame('10.10.0.2', $budi->ip_address);
        $this->assertSame(Customer::SERVICE_PPP, $budi->mikrotik_service_type);
        $this->assertSame('*1', $budi->mikrotik_id);
        $this->assertSame(Customer::STATUS_ACTIVE, $budi->status);
        $this->assertNotNull($budi->imported_at);

        $siti = Customer::query()->forTenant($tenant->getKey())->where('mikrotik_username', 'siti02')->firstOrFail();
        $this->assertSame('081298765432', $siti->whatsapp);

        $tono = Customer::query()->forTenant($tenant->getKey())->where('mikrotik_username', 'tono03')->firstOrFail();
        $this->assertSame(Customer::STATUS_INACTIVE, $tono->status);
    }

    public function test_import_skips_duplicates_and_is_idempotent(): void
    {
        [$tenant, $admin, $router] = $this->tenantWithAdmin();

        $this->customerWithUsername($tenant, 'budi01');

        $this->fakeMikroTik()->ppp = $this->pppFixtures();

        $payload = [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
            'selected' => ['ppp:*1', 'ppp:*2'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.customers.import.confirm'), $payload)
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '1 pelanggan baru diimpor'));

        $this->assertSame(2, Customer::query()->forTenant($tenant->getKey())->count());

        // Impor ulang: tidak boleh menambah duplikat baru.
        $this->actingAs($admin)
            ->post(route('admin.customers.import.confirm'), $payload)
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '2 dilewati'));

        $this->assertSame(2, Customer::query()->forTenant($tenant->getKey())->count());
    }

    public function test_import_requires_at_least_one_source(): void
    {
        [, $admin, $router] = $this->tenantWithAdmin();

        $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => [],
        ])->assertSessionHasErrors('sources');
    }

    public function test_import_rejects_router_of_another_tenant(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        $otherTenant = Tenant::factory()->create();
        $foreignRouter = Router::factory()->forTenant($otherTenant)->create();

        $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $foreignRouter->getKey(),
            'sources' => ['ppp'],
        ])->assertSessionHasErrors('router_id');
    }

    public function test_preview_shows_friendly_error_when_router_is_unreachable(): void
    {
        [, $admin, $router] = $this->tenantWithAdmin();

        $fake = $this->fakeMikroTik();
        $fake->failWith = 'timed out';

        $this->actingAs($admin)->post(route('admin.customers.import.preview'), [
            'router_id' => $router->getKey(),
            'sources' => ['ppp'],
        ])->assertRedirect(route('admin.customers.import'))
            ->assertSessionHasErrors('router_id');

        $router->refresh();

        $this->assertSame(Router::SYNC_FAILED, $router->last_sync_status);
        $this->assertStringNotContainsString('timed out', (string) $router->last_sync_message);
    }

    public function test_customers_are_isolated_between_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $adminA = User::factory()->admin()->forTenant($tenantA)->create();
        Customer::factory()->forTenant($tenantA)->create(['name' => 'Pelanggan A']);
        Customer::factory()->forTenant($tenantB)->create(['name' => 'Pelanggan B']);

        $this->actingAs($adminA)
            ->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Pelanggan A')
            ->assertDontSee('Pelanggan B');
    }

    /**
     * Nomor internet unik **global**: kode mitra 3 digit menjadi prefiks,
     * sehingga dua mitra tidak mungkin memakai nomor yang sama.
     */
    public function test_internet_numbers_are_globally_unique_with_tenant_prefix(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $customerA = Customer::factory()->forTenant($tenantA)->create();
        $customerB = Customer::factory()->forTenant($tenantB)->create();

        $this->assertNotSame($customerA->internet_number, $customerB->internet_number);
        $this->assertStringStartsWith($tenantA->numberPrefix(), $customerA->internet_number);
        $this->assertStringStartsWith($tenantB->numberPrefix(), $customerB->internet_number);
        $this->assertSame(2, Customer::query()->withoutTenantScope()->distinct()->count('internet_number'));
    }

    public function test_petugas_cannot_import_customers(): void
    {
        $tenant = Tenant::factory()->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)->get(route('admin.customers.import'))->assertForbidden();
    }

    public function test_import_form_shows_three_source_checkboxes(): void
    {
        [, $admin, $router] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->get(route('admin.customers.import'))
            ->assertOk()
            ->assertSee('value="ppp"', false)
            ->assertSee('value="hotspot"', false)
            ->assertSee('value="dhcp"', false)
            ->assertSee('/ppp/secret/print')
            ->assertSee('/ip/hotspot/user/print')
            ->assertSee('/ip/dhcp-server/lease/print')
            ->assertSee('Hanya lease static')
            ->assertSee($router->name);
    }

    public function test_superadmin_can_view_customers_across_tenants_read_only(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        Customer::factory()->forTenant($tenantA)->create(['name' => 'Pelanggan Mitra A']);
        Customer::factory()->forTenant($tenantB)->create(['name' => 'Pelanggan Mitra B']);

        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Pelanggan Mitra A')
            ->assertSee('Pelanggan Mitra B')
            ->assertSee('hanya baca')
            ->assertDontSee('Impor dari MikroTik');
    }

    public function test_superadmin_cannot_write_without_tenant_context(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $tenant = Tenant::factory()->create();
        $router = Router::factory()->forTenant($tenant)->create();

        // Super Admin tidak terikat mitra: aksi tulis harus ditolak.
        $this->actingAs($superadmin)->get(route('admin.customers.create'))->assertForbidden();
        $this->actingAs($superadmin)->get(route('admin.routers.create'))->assertForbidden();
        $this->actingAs($superadmin)->get(route('admin.customers.import'))->assertForbidden();

        // Namun daftar router lintas mitra tetap boleh dilihat.
        $this->actingAs($superadmin)
            ->get(route('admin.routers.index'))
            ->assertOk()
            ->assertSee($router->name);
    }

    public function test_admin_can_open_customer_forms(): void
    {
        [, $admin, $router] = $this->tenantWithAdmin();
        $customer = Customer::factory()->onRouter($router)->create([
            'name' => 'Pelanggan Form',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.customers.create'))
            ->assertOk()
            ->assertSee('Nomor Internet')
            ->assertSee('Generate')
            ->assertSee('Biaya Bulanan (Rp)');

        $this->actingAs($admin)
            ->get(route('admin.customers.edit', $customer))
            ->assertOk()
            ->assertSee($customer->internet_number)
            ->assertSee('Pelanggan Form');
    }

    public function test_manual_customer_rejects_router_of_another_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $otherTenant = Tenant::factory()->create();
        $foreignRouter = Router::factory()->forTenant($otherTenant)->create();

        $this->actingAs($admin)->post(route('admin.customers.store'), [
            'internet_number' => $this->internetNumberFor($tenant, 9),
            'name' => 'Pelanggan Baru',
            'status' => Customer::STATUS_ACTIVE,
            'mikrotik_service_type' => Customer::SERVICE_PPP,
            'router_id' => $foreignRouter->getKey(),
        ])->assertSessionHasErrors('router_id');
    }
}
