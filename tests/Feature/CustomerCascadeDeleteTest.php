<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Menghapus pelanggan harus ikut membersihkan seluruh data turunannya:
 * tagihan (termasuk tunggakan) dan riwayat pembayaran.
 */
class CustomerCascadeDeleteTest extends TestCase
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
    protected function tenantWithCustomer(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create();

        return [$tenant, $admin, $customer];
    }

    /**
     * Buat 1 tagihan lunas + 1 tagihan terbuka (tunggakan) + 2 pembayaran.
     */
    protected function seedBilling(Customer $customer): array
    {
        $paid = Invoice::factory()->forCustomer($customer)->period(2026, 6)->create([
            'base_amount' => 150000,
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
            'due_date' => '2026-06-10',
        ]);

        $open = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'arrears_amount' => 150000,
            'due_date' => '2026-07-10',
        ]);

        $payments = collect([
            Payment::factory()->forInvoice($paid)->create([
                'amount' => 150000,
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
            ]),
            Payment::factory()->forInvoice($paid)->create([
                'amount' => 25000,
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
            ]),
        ]);

        return [$paid, $open, $payments];
    }

    public function test_deleting_customer_removes_invoices_and_payments(): void
    {
        [$tenant, $admin, $customer] = $this->tenantWithCustomer();
        [$paid, $open, $payments] = $this->seedBilling($customer);

        $this->assertSame(2, Invoice::query()->withoutTenantScope()->count());
        $this->assertSame(2, Payment::query()->withoutTenantScope()->count());

        $this->actingAs($admin)
            ->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.index'));

        // Pelanggan & turunannya hilang dari query aplikasi.
        $this->assertNull(Customer::query()->find($customer->getKey()));
        $this->assertSame(0, Invoice::query()->withoutTenantScope()->count());
        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());

        // Ter-soft delete (bukan hilang permanen) sehingga masih dapat dipulihkan.
        $this->assertSoftDeleted('customers', ['id' => $customer->getKey()]);
        $this->assertSoftDeleted('invoices', ['id' => $paid->getKey()]);
        $this->assertSoftDeleted('invoices', ['id' => $open->getKey()]);
        $this->assertSoftDeleted('payments', ['id' => $payments->first()->getKey()]);
    }

    public function test_cascade_does_not_touch_other_customers(): void
    {
        [$tenant, $admin, $customer] = $this->tenantWithCustomer();
        $this->seedBilling($customer);

        $other = Customer::factory()->forTenant($tenant)->create();
        Invoice::factory()->forCustomer($other)->period(2026, 7)->create(['base_amount' => 200000]);
        Payment::factory()->forInvoice(Invoice::query()->withoutTenantScope()->where('customer_id', $other->getKey())->first())
            ->create(['amount' => 200000]);

        $this->actingAs($admin)->delete(route('admin.customers.destroy', $customer));

        $this->assertSame(1, Invoice::query()->withoutTenantScope()->count());
        $this->assertSame(1, Payment::query()->withoutTenantScope()->count());
        $this->assertSame($other->getKey(), Invoice::query()->withoutTenantScope()->value('customer_id'));
    }

    public function test_force_delete_removes_children_permanently(): void
    {
        [, , $customer] = $this->tenantWithCustomer();
        $this->seedBilling($customer);

        $customer->forceDelete();

        $this->assertSame(0, Invoice::query()->withTrashed()->withoutTenantScope()->count());
        $this->assertSame(0, Payment::query()->withTrashed()->withoutTenantScope()->count());
        $this->assertDatabaseMissing('customers', ['id' => $customer->getKey()]);
    }

    public function test_bulk_delete_cascades_for_every_selected_customer(): void
    {
        [$tenant, $admin, $first] = $this->tenantWithCustomer();
        $this->seedBilling($first);

        $second = Customer::factory()->forTenant($tenant)->create();
        Invoice::factory()->forCustomer($second)->period(2026, 7)->create(['base_amount' => 100000]);

        $untouched = Customer::factory()->forTenant($tenant)->create();
        Invoice::factory()->forCustomer($untouched)->period(2026, 7)->create(['base_amount' => 50000]);

        $this->actingAs($admin)
            ->delete(route('admin.customers.bulk'), [
                'ids' => [$first->getKey(), $second->getKey()],
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertNull(Customer::query()->find($first->getKey()));
        $this->assertNull(Customer::query()->find($second->getKey()));
        $this->assertNotNull(Customer::query()->find($untouched->getKey()));

        // Hanya tagihan pelanggan yang tidak dihapus yang tersisa.
        $this->assertSame(1, Invoice::query()->withoutTenantScope()->count());
        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
    }
}
