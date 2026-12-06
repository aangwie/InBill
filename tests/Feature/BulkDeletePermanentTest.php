<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InternetNumberRecord;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Settlement;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bulk delete harus menghapus baris langsung dari database (hard delete),
 * berbeda dengan hapus satuan yang tetap memakai soft delete.
 */
class BulkDeletePermanentTest extends TestCase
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

    /**
     * Pastikan baris benar-benar hilang (bukan hanya soft deleted).
     */
    protected function assertPurged(string $table, int $id): void
    {
        $this->assertSame(
            0,
            DB::table($table)->where('id', $id)->count(),
            "Baris {$table}#{$id} seharusnya terhapus permanen."
        );
    }

    public function test_customer_bulk_delete_purges_customer_and_all_billing_history(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
        ]);
        $payment = Payment::factory()->forInvoice($invoice)->create(['amount' => 150000]);

        $this->actingAs($admin)
            ->delete(route('admin.customers.bulk'), ['ids' => [$customer->getKey()]])
            ->assertRedirect();

        $this->assertPurged('customers', $customer->getKey());
        $this->assertPurged('invoices', $invoice->getKey());
        $this->assertPurged('payments', $payment->getKey());
    }

    public function test_customer_single_delete_still_uses_soft_delete(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect();

        // Hapus satuan tetap dapat dipulihkan.
        $this->assertSoftDeleted('customers', ['id' => $customer->getKey()]);
    }

    public function test_router_bulk_delete_is_permanent(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $router = Router::factory()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->onRouter($router)->create();

        $this->actingAs($admin)
            ->delete(route('admin.routers.bulk'), ['ids' => [$router->getKey()]])
            ->assertRedirect();

        $this->assertPurged('routers', $router->getKey());
        $this->assertNotNull($customer->fresh());
        $this->assertNull($customer->fresh()->router_id);
    }

    public function test_invoice_bulk_delete_is_permanent_including_payments(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create(['base_amount' => 150000]);
        $payment = Payment::factory()->forInvoice($invoice)->create(['amount' => 150000]);

        $this->actingAs($admin)
            ->delete(route('admin.invoices.bulk'), ['ids' => [$invoice->getKey()]])
            ->assertRedirect();

        $this->assertPurged('invoices', $invoice->getKey());
        $this->assertPurged('payments', $payment->getKey());
    }

    public function test_payment_bulk_delete_is_permanent_and_reverses_invoice(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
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

        $this->assertPurged('payments', $payment->getKey());

        // Tagihan tetap ada, nominalnya dikoreksi.
        $this->assertDatabaseHas('invoices', ['id' => $invoice->getKey()]);
        $this->assertEquals(0, (float) $invoice->fresh()->paid_amount);
        $this->assertNotSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_package_bulk_delete_is_permanent(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $package = Package::factory()->forTenant($tenant)->create(['monthly_fee' => 150000]);
        $customer = Customer::factory()->forTenant($tenant)->create();
        $customer->applyPackage($package);

        $this->actingAs($admin)
            ->delete(route('admin.packages.bulk'), ['ids' => [$package->getKey()]])
            ->assertRedirect();

        $this->assertPurged('packages', $package->getKey());
        $this->assertNull($customer->fresh()->package_id);
        $this->assertEquals(150000, (float) $customer->fresh()->monthly_fee);
    }

    public function test_claim_bulk_delete_is_permanent_and_releases_payments(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $claim = Settlement::factory()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create(['base_amount' => 150000]);

        $payment = Payment::factory()->forInvoice($invoice)->gateway()->create([
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
            'settlement_id' => $claim->getKey(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.claims.bulk'), ['ids' => [$claim->getKey()]])
            ->assertRedirect();

        $this->assertPurged('settlements', $claim->getKey());
        $this->assertDatabaseHas('payments', ['id' => $payment->getKey(), 'settlement_id' => null]);
    }

    public function test_tenant_bulk_delete_is_permanent(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $empty = Tenant::factory()->create();

        $this->actingAs($superadmin)
            ->delete(route('admin.tenants.bulk'), ['ids' => [$empty->getKey()]])
            ->assertRedirect();

        $this->assertPurged('tenants', $empty->getKey());
    }

    public function test_arrears_bulk_delete_is_permanent(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();
        $customer = Customer::factory()->forTenant($tenant)->create();

        $open = Invoice::factory()->forCustomer($customer)->period(2026, 6)->create([
            'base_amount' => 150000,
            'due_date' => '2026-06-10',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.arrears.bulk'), ['ids' => [$customer->getKey()]])
            ->assertRedirect();

        $this->assertPurged('invoices', $open->getKey());
    }

    /**
     * Nomor internet yang sudah terbit TIDAK boleh dipakai ulang, bahkan
     * setelah pelanggannya dihapus permanen (ledger `internet_numbers`).
     */
    public function test_internet_number_is_never_reused_after_permanent_delete(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $existing = Customer::factory()->forTenant($tenant)->create();
        $number = $existing->internet_number;

        $this->actingAs($admin)
            ->delete(route('admin.customers.bulk'), ['ids' => [$existing->getKey()]]);

        // Baris pelanggan hilang, tetapi nomornya tetap tercatat di ledger.
        $this->assertSame(
            0,
            Customer::query()->withoutTenantScope()->withTrashed()->where('internet_number', $number)->count()
        );

        $this->assertSame(
            1,
            InternetNumberRecord::query()->where('number', $number)->count()
        );

        // Memakai nomor lama harus ditolak.
        $this->actingAs($admin)
            ->post(route('admin.customers.store'), [
                'internet_number' => $number,
                'name' => 'Pelanggan Baru',
                'status' => Customer::STATUS_ACTIVE,
                'mikrotik_service_type' => Customer::SERVICE_PPP,
            ])
            ->assertSessionHasErrors('internet_number');

        // Nomor otomatis berikutnya juga melewati nomor yang sudah terpakai.
        $this->actingAs($admin)
            ->post(route('admin.customers.store'), [
                'name' => 'Pelanggan Baru',
                'status' => Customer::STATUS_ACTIVE,
                'mikrotik_service_type' => Customer::SERVICE_PPP,
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame(
            $number,
            Customer::query()->withoutTenantScope()->where('name', 'Pelanggan Baru')->value('internet_number')
        );
    }
}
