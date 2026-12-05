<?php

namespace Tests\Feature\Billing;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Customer}
     */
    protected function tenantWithAdmin(int $dueDay = 5): array
    {
        $tenant = Tenant::factory()->create([
            'settings' => ['billing_due_day' => $dueDay],
        ]);

        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create([
            'name' => 'Budi Santoso',
            'internet_number' => 'budi01',
            'monthly_fee' => 150000,
        ]);

        return [$tenant, $admin, $customer];
    }

    public function test_admin_can_view_the_invoice_index(): void
    {
        [$tenant, $admin, $customer] = $this->tenantWithAdmin();

        Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'arrears_amount' => 50000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.invoices.index', ['year' => 2026, 'month' => 7]))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('budi01')
            ->assertSee('Rp 200.000')
            ->assertSee('Rp 50.000')
            ->assertSee('Belum Bayar');
    }

    public function test_admin_can_generate_invoices_from_web(): void
    {
        [$tenant, $admin, $customer] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->post(route('admin.invoices.generate'), [
                'period_month' => 7,
                'period_year' => 2026,
            ])
            ->assertRedirect(route('admin.invoices.index', ['year' => 2026, 'month' => 7]))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, '1 tagihan dibuat'));

        $invoice = Invoice::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame($customer->getKey(), $invoice->customer_id);
        $this->assertSame('2026-07-05', $invoice->due_date->toDateString());
        $this->assertEquals(150000, (float) $invoice->total_amount);
    }

    public function test_admin_can_mark_an_invoice_as_paid(): void
    {
        [$tenant, $admin, $customer] = $this->tenantWithAdmin();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.invoices.show', $invoice))
            ->post(route('admin.invoices.pay', $invoice))
            ->assertRedirect(route('admin.invoices.show', $invoice));

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(150000, (float) $invoice->paid_amount);
        $this->assertNotNull($invoice->paid_at);
    }

    public function test_admin_can_update_the_billing_due_day(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->from(route('admin.invoices.index'))
            ->put(route('admin.billing.settings'), ['billing_due_day' => 10])
            ->assertRedirect(route('admin.invoices.index'));

        $this->assertSame(10, $tenant->fresh()->billingDueDay());
    }

    public function test_billing_due_day_must_be_between_1_and_28(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->put(route('admin.billing.settings'), ['billing_due_day' => 31])
            ->assertSessionHasErrors('billing_due_day');
    }

    public function test_petugas_cannot_generate_or_change_billing_settings(): void
    {
        [$tenant, , $customer] = $this->tenantWithAdmin();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)
            ->post(route('admin.invoices.generate'), ['period_month' => 7, 'period_year' => 2026])
            ->assertForbidden();

        $this->actingAs($petugas)
            ->put(route('admin.billing.settings'), ['billing_due_day' => 10])
            ->assertForbidden();
    }

    public function test_invoice_index_is_isolated_between_tenants(): void
    {
        [, $adminA, $customerA] = $this->tenantWithAdmin();

        $tenantB = Tenant::factory()->create();
        $customerB = Customer::factory()->forTenant($tenantB)->create([
            'name' => 'Pelanggan Mitra B',
            'internet_number' => 'milik-b',
        ]);

        Invoice::factory()->forCustomer($customerA)->period(2026, 7)->create();
        Invoice::factory()->forCustomer($customerB)->period(2026, 7)->create();

        $this->actingAs($adminA)
            ->get(route('admin.invoices.index', ['year' => 2026, 'month' => 7]))
            ->assertOk()
            ->assertSee('budi01')
            ->assertDontSee('Pelanggan Mitra B');
    }

    public function test_admin_cannot_open_invoice_of_another_tenant(): void
    {
        [, $adminA] = $this->tenantWithAdmin();

        $tenantB = Tenant::factory()->create();
        $customerB = Customer::factory()->forTenant($tenantB)->create();
        $foreign = Invoice::factory()->forCustomer($customerB)->period(2026, 7)->create();

        $this->actingAs($adminA)
            ->get(route('admin.invoices.show', $foreign))
            ->assertNotFound();
    }

    public function test_arrears_report_lists_customers_with_outstanding_debt(): void
    {
        [, $admin, $customer] = $this->tenantWithAdmin();

        Invoice::factory()->forCustomer($customer)->period(2026, 6)->create([
            'base_amount' => 150000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.arrears.index'))
            ->assertOk()
            ->assertSee('Laporan Tunggakan')
            ->assertSee('Budi Santoso')
            ->assertSee('Rp 150.000');
    }

    public function test_superadmin_can_view_invoices_but_cannot_generate(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->forTenant($tenant)->create();
        Invoice::factory()->forCustomer($customer)->period(2026, 7)->create();

        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->get(route('admin.invoices.index', ['year' => 2026, 'month' => 7]))
            ->assertOk()
            ->assertSee($tenant->code);

        $this->actingAs($superadmin)
            ->post(route('admin.invoices.generate'), ['period_month' => 7, 'period_year' => 2026])
            ->assertForbidden();
    }
}
