<?php

namespace Tests\Feature\Payments;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use InteractsWithPayments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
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

    public function test_virtual_account_charge_creates_pending_payment(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $fake = $this->fakeGateway();

        $this->actingAs($admin)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'va_bca'])
            ->assertRedirect();

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(Payment::METHOD_GATEWAY, $payment->method);
        $this->assertSame('va_bca', $payment->channel);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('8808123456789012', $payment->va_number);
        $this->assertSame($payment->payment_number, $payment->external_id);
        $this->assertNotNull($payment->expires_at);
        $this->assertEquals(150000, (float) $payment->amount);

        // Tagihan belum lunas sebelum webhook masuk.
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);

        $this->assertCount(1, $fake->charges);
        $this->assertSame('va_bca', $fake->charges[0]['channel']);
    }

    public function test_qris_charge_stores_qr_string(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->fakeGateway();

        $this->actingAs($admin)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'qris'])
            ->assertRedirect();

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame('qris', $payment->channel);
        $this->assertNotNull($payment->qr_string);
        $this->assertNotNull($payment->payment_url);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
    }

    public function test_gateway_failure_marks_payment_failed(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $fake = $this->fakeGateway();
        $fake->failWith = 'insufficient balance';

        $this->actingAs($admin)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'qris'])
            ->assertSessionHasErrors('payment');

        $payment = Payment::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertStringNotContainsString('insufficient', (string) $payment->notes);
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
    }

    public function test_petugas_cannot_create_gateway_charge(): void
    {
        [$tenant, , $invoice] = $this->tenantWithInvoice();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'qris'])
            ->assertForbidden();
    }

    public function test_charge_rejected_for_already_paid_invoice(): void
    {
        [, $admin, $invoice] = $this->tenantWithInvoice();

        $invoice->markPaid();
        $this->fakeGateway();

        $this->actingAs($admin)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'qris'])
            ->assertSessionHasErrors('payment');
    }
}
