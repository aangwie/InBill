<?php

namespace Tests\Feature\Payments;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentRecordingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Invoice}
     */
    protected function tenantWithInvoice(float $amount = 150000): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $customer = Customer::factory()->forTenant($tenant)->create([
            'name' => 'Budi Santoso',
            'internet_number' => 'budi01',
        ]);

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => $amount,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        return [$tenant, $admin, $invoice];
    }

    public function test_cash_payment_marks_invoice_paid_and_records_collector(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
                'notes' => 'Diterima di kantor',
            ])
            ->assertRedirect(route('admin.invoices.show', $invoice))
            ->assertSessionHasNoErrors();

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(Payment::METHOD_CASH, $payment->method);
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame($admin->getKey(), $payment->collected_by);
        $this->assertNotNull($payment->collected_at);
        $this->assertNotNull($payment->paid_at);
        $this->assertEquals(150000, (float) $payment->amount);
        $this->assertStringStartsWith('PAY/202607/'.$tenant->code.'/', $payment->payment_number);

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(150000, (float) $invoice->paid_amount);
    }

    public function test_transfer_payment_stores_proof_on_private_disk(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_TRANSFER,
                'amount' => 150000,
                'proof' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertNotNull($payment->proof_path);
        $this->assertStringStartsWith('payment-proofs/'.$tenant->id.'/', $payment->proof_path);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_transfer_requires_proof_file(): void
    {
        [, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_TRANSFER,
                'amount' => 150000,
            ])
            ->assertSessionHasErrors('proof');

        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
    }

    public function test_partial_payment_keeps_invoice_unpaid_until_settled(): void
    {
        [, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)->post(route('admin.invoices.payments.store', $invoice), [
            'method' => Payment::METHOD_CASH,
            'amount' => 100000,
        ])->assertSessionHasNoErrors();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertEquals(100000, (float) $invoice->paid_amount);
        $this->assertEquals(50000, $invoice->outstandingAmount());

        $this->actingAs($admin)->post(route('admin.invoices.payments.store', $invoice), [
            'method' => Payment::METHOD_CASH,
            'amount' => 50000,
        ])->assertSessionHasNoErrors();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(150000, (float) $invoice->paid_amount);
        $this->assertSame(2, Payment::query()->withoutTenantScope()->count());
    }

    public function test_payment_above_outstanding_is_rejected(): void
    {
        [, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 200000,
            ])
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
        $this->assertEquals(0, (float) $invoice->fresh()->paid_amount);
    }

    public function test_payment_on_already_paid_invoice_is_rejected(): void
    {
        [, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)->post(route('admin.invoices.payments.store', $invoice), [
            'method' => Payment::METHOD_CASH,
            'amount' => 150000,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 50000,
            ])
            ->assertSessionHasErrors('payment');

        $this->assertSame(1, Payment::query()->withoutTenantScope()->count());
    }

    public function test_mark_paid_shortcut_creates_a_cash_payment_record(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($admin)
            ->post(route('admin.invoices.pay', $invoice))
            ->assertRedirect();

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(Payment::METHOD_CASH, $payment->method);
        $this->assertSame($admin->getKey(), $payment->collected_by);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_petugas_can_record_cash_payment(): void
    {
        [$tenant, , $invoice] = $this->tenantWithInvoice();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertSessionHasNoErrors();

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame($petugas->getKey(), $payment->collected_by);
    }

    public function test_admin_cannot_record_payment_for_another_tenant_invoice(): void
    {
        [, $adminA] = $this->tenantWithInvoice();

        $tenantB = Tenant::factory()->create();
        $customerB = Customer::factory()->forTenant($tenantB)->create();
        $foreignInvoice = Invoice::factory()->forCustomer($customerB)->period(2026, 7)->create([
            'base_amount' => 150000,
        ]);

        $this->actingAs($adminA)
            ->post(route('admin.invoices.payments.store', $foreignInvoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertNotFound();

        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
    }

    public function test_payment_index_is_isolated_between_tenants(): void
    {
        [$tenantA, $adminA, $invoiceA] = $this->tenantWithInvoice();

        Payment::factory()->forInvoice($invoiceA)->collectedBy($adminA)->create([
            'payment_number' => 'PAY/202607/MTR-A/0001',
        ]);

        $tenantB = Tenant::factory()->create();
        $customerB = Customer::factory()->forTenant($tenantB)->create();
        $invoiceB = Invoice::factory()->forCustomer($customerB)->period(2026, 7)->create();
        Payment::factory()->forInvoice($invoiceB)->create(['payment_number' => 'PAY/202607/MTR-B/0001']);

        $this->actingAs($adminA)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('PAY/202607/MTR-A/0001')
            ->assertDontSee('PAY/202607/MTR-B/0001');
    }

    public function test_superadmin_cannot_record_payment_without_tenant_context(): void
    {
        [, , $invoice] = $this->tenantWithInvoice();
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertForbidden();
    }
}
