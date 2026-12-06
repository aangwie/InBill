<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileDashboardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_dashboard_returns_tenant_summary_for_admin(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Netindo']);
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create(['monthly_fee' => 150000]);

        Invoice::factory()->forCustomer($customer)->period(now()->year, now()->month)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('scope', 'tenant')
            ->assertJsonPath('tenant.name', 'Netindo')
            ->assertJsonPath('billing.currency', 'IDR')
            ->assertJsonPath('billing.invoices_this_month', 1)
            ->assertJsonCount(1, 'recent_invoices')
            ->assertJsonCount(1, 'urgent_invoices');
    }

    public function test_dashboard_returns_platform_summary_for_super_admin(): void
    {
        $superAdmin = User::factory()->superadmin()->create();
        Tenant::factory()->count(2)->create();

        Sanctum::actingAs($superAdmin);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('scope', 'platform')
            ->assertJsonPath('platform.tenants_total', 2)
            ->assertJsonCount(2, 'recent_tenants');
    }

    public function test_package_list_is_scoped_to_tenant_and_requires_permission(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        Package::factory()->forTenant($tenant)->priced(150000)->create(['name' => 'Paket 10 Mbps']);
        Package::factory()->create(['name' => 'Paket Mitra Lain']);

        Sanctum::actingAs($admin);

        $this->getJson('/api/packages')
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('data.0.name', 'Paket 10 Mbps')
            ->assertJsonPath('data.0.monthly_fee', 150000);
    }

    public function test_invoice_list_can_be_filtered_by_customer(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customerA = Customer::factory()->forTenant($tenant)->create();
        $customerB = Customer::factory()->forTenant($tenant)->create();

        Invoice::factory()->forCustomer($customerA)->period(2026, 7)->create();
        Invoice::factory()->forCustomer($customerB)->period(2026, 7)->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/invoices?year=2026&month=7&customer_id='.$customerA->getKey())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer.id', $customerA->getKey());
    }
}
