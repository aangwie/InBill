<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Settlement;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Tabel bergaya datatable: slicing (per_page), sorting, dan bulk delete.
 *
 * Menu Pengguna sengaja dikecualikan dari bulk delete.
 */
class DataTableTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_customer_table_slices_rows_per_page(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        Customer::factory()->count(12)->forTenant($tenant)->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.customers.index', ['per_page' => 10]))
            ->assertOk();

        $this->assertCount(10, $response->viewData('customers')->items());
        $this->assertSame(12, $response->viewData('customers')->total());
        $this->assertSame(10, $response->viewData('perPage'));

        $second = $this->actingAs($admin)
            ->get(route('admin.customers.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk();

        $this->assertCount(2, $second->viewData('customers')->items());
    }

    public function test_invalid_per_page_falls_back_to_default(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        $response = $this->actingAs($admin)
            ->get(route('admin.customers.index', ['per_page' => 9999]))
            ->assertOk();

        $this->assertSame(15, $response->viewData('perPage'));
    }

    public function test_sorting_uses_whitelisted_column_only(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        Customer::factory()->forTenant($tenant)->create(['name' => 'Zulkifli']);
        Customer::factory()->forTenant($tenant)->create(['name' => 'Ahmad']);

        $ascending = $this->actingAs($admin)
            ->get(route('admin.customers.index', ['sort' => 'name', 'dir' => 'asc']))
            ->assertOk();

        $this->assertSame('Ahmad', $ascending->viewData('customers')->first()->name);

        // Kolom di luar whitelist diabaikan (tidak error / tidak injeksi).
        $this->actingAs($admin)
            ->get(route('admin.customers.index', ['sort' => 'password', 'dir' => 'asc']))
            ->assertOk();
    }

    public function test_customer_bulk_delete_only_affects_own_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $mine = Customer::factory()->count(2)->forTenant($tenant)->create();
        $foreign = Customer::factory()->forTenant(Tenant::factory()->create())->create();

        $this->actingAs($admin)
            ->delete(route('admin.customers.bulk'), ['ids' => [
                $mine->first()->getKey(),
                $mine->last()->getKey(),
                $foreign->getKey(),
            ]])
            ->assertRedirect();

        $this->assertSame(0, Customer::query()->withoutTenantScope()->where('tenant_id', $tenant->getKey())->count());
        $this->assertNotNull(Customer::query()->withoutTenantScope()->find($foreign->getKey()));
    }

    public function test_bulk_delete_requires_at_least_one_selection(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->delete(route('admin.customers.bulk'), ['ids' => []])
            ->assertSessionHasErrors('bulk');
    }

    public function test_router_bulk_delete_keeps_customers(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $routers = Router::factory()->count(2)->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->onRouter($routers->first())->create();

        $this->actingAs($admin)
            ->delete(route('admin.routers.bulk'), ['ids' => $routers->pluck('id')->all()])
            ->assertRedirect();

        $this->assertSame(0, Router::query()->withoutTenantScope()->count());
        $this->assertNotNull($customer->fresh());
        $this->assertNull($customer->fresh()->router_id);
    }

    public function test_invoice_bulk_delete_removes_related_payments(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create();

        $invoices = collect([
            Invoice::factory()->forCustomer($customer)->period(2026, 6)->create(),
            Invoice::factory()->forCustomer($customer)->period(2026, 7)->create(),
        ]);
        Payment::factory()->forInvoice($invoices->first())->create(['amount' => 50000]);

        $this->actingAs($admin)
            ->delete(route('admin.invoices.bulk'), ['ids' => $invoices->pluck('id')->all()])
            ->assertRedirect();

        $this->assertSame(0, Invoice::query()->withoutTenantScope()->count());
        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
    }

    public function test_payment_bulk_delete_reverses_invoice_amount(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create();

        $invoice = Invoice::factory()->forCustomer($customer)->create([
            'base_amount' => 150000,
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $payment = Payment::factory()->forInvoice($invoice)->create([
            'amount' => 150000,
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.payments.bulk'), ['ids' => [$payment->getKey()]])
            ->assertRedirect();

        $invoice->refresh();

        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
        $this->assertEquals(0, (float) $invoice->paid_amount);
        $this->assertNotSame(Invoice::STATUS_PAID, $invoice->status);
    }

    public function test_claim_bulk_delete_releases_payments_but_protects_transferred_claims(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $pending = Settlement::factory()->forTenant($tenant)->create();
        $paid = Settlement::factory()->forTenant($tenant)->paid()->create();

        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->create(['base_amount' => 150000]);

        $payment = Payment::factory()->forInvoice($invoice)->gateway()->create([
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
            'settlement_id' => $pending->getKey(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.claims.bulk'), ['ids' => [$pending->getKey(), $paid->getKey()]])
            ->assertRedirect();

        // Bulk delete = hard delete: baris benar-benar hilang dari database.
        $this->assertDatabaseMissing('settlements', ['id' => $pending->getKey()]);
        $this->assertDatabaseHas('settlements', ['id' => $paid->getKey()]);
        $this->assertNull($payment->fresh()->settlement_id);
        $this->assertTrue($payment->fresh()->isClaimable());
    }

    public function test_tenant_bulk_delete_skips_tenants_with_users(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $withUsers = Tenant::factory()->create();
        User::factory()->admin()->forTenant($withUsers)->create();

        $empty = Tenant::factory()->create();

        $this->actingAs($superadmin)
            ->delete(route('admin.tenants.bulk'), ['ids' => [$withUsers->getKey(), $empty->getKey()]])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertNotNull(Tenant::query()->find($withUsers->getKey()));
        $this->assertNull(Tenant::query()->find($empty->getKey()));
    }

    public function test_users_menu_has_no_bulk_delete_route(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        // Rute bulk delete untuk menu Pengguna memang tidak didaftarkan.
        $this->assertFalse(Route::has('admin.users.bulk'));

        $this->actingAs($admin)
            ->delete('/admin/users/bulk', ['ids' => [1, 2]])
            ->assertNotFound();
    }

    public function test_arrears_table_supports_search_and_slicing(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $budi = Customer::factory()->forTenant($tenant)->create(['name' => 'Budi Santoso']);
        $siti = Customer::factory()->forTenant($tenant)->create(['name' => 'Siti Aminah']);

        foreach ([$budi, $siti] as $customer) {
            Invoice::factory()->forCustomer($customer)->period(2026, 6)->create([
                'base_amount' => 150000,
                'due_date' => '2026-06-10',
            ]);
        }

        $all = $this->actingAs($admin)
            ->get(route('admin.arrears.index'))
            ->assertOk();

        $this->assertSame(2, $all->viewData('rows')->total());

        $filtered = $this->actingAs($admin)
            ->get(route('admin.arrears.index', ['search' => 'budi']))
            ->assertOk();

        $this->assertSame(1, $filtered->viewData('rows')->total());
        $this->assertSame('Budi Santoso', $filtered->viewData('rows')->first()['name']);
    }

    public function test_arrears_bulk_delete_removes_open_invoices_only(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create();

        $open = Invoice::factory()->forCustomer($customer)->period(2026, 6)->create([
            'base_amount' => 150000,
            'due_date' => '2026-06-10',
        ]);

        $paid = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
            'due_date' => '2026-07-10',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.arrears.bulk'), ['ids' => [$customer->getKey()]])
            ->assertRedirect();

        // Invoice terbuka terhapus permanen; invoice lunas tidak disentuh.
        $this->assertDatabaseMissing('invoices', ['id' => $open->getKey()]);
        $this->assertDatabaseHas('invoices', ['id' => $paid->getKey()]);
    }
}
