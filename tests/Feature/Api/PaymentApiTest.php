<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class PaymentApiTest extends TestCase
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
    protected function tenantWithInvoice(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $customer = Customer::factory()->forTenant($tenant)->create([
            'name' => 'Budi Santoso',
            'internet_number' => 'budi01',
        ]);

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        Sanctum::actingAs($admin);

        return [$tenant, $admin, $invoice];
    }

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/payments')->assertUnauthorized();
    }

    public function test_api_records_cash_payment_and_marks_invoice_paid(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->postJson("/api/invoices/{$invoice->getKey()}/payments", [
            'method' => Payment::METHOD_CASH,
            'amount' => 150000,
            'notes' => 'Setor tunai',
        ])
            ->assertCreated()
            ->assertJsonPath('data.method', Payment::METHOD_CASH)
            ->assertJsonPath('data.status', Payment::STATUS_PAID)
            ->assertJsonPath('data.amount', 150000)
            ->assertJsonPath('data.collector.id', $admin->getKey())
            ->assertJsonPath('data.invoice.status', Invoice::STATUS_PAID);

        $this->assertSame(1, Payment::query()->forTenant($tenant->getKey())->count());
    }

    public function test_api_rejects_payment_above_outstanding(): void
    {
        [, , $invoice] = $this->tenantWithInvoice();

        $this->postJson("/api/invoices/{$invoice->getKey()}/payments", [
            'method' => Payment::METHOD_CASH,
            'amount' => 999999,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'payment_rejected');
    }

    public function test_api_creates_gateway_charge(): void
    {
        [$tenant, , $invoice] = $this->tenantWithInvoice();
        $this->fakeGateway();

        $this->postJson("/api/invoices/{$invoice->getKey()}/charge", ['channel' => 'va_bni'])
            ->assertCreated()
            ->assertJsonPath('data.method', Payment::METHOD_GATEWAY)
            ->assertJsonPath('data.channel', 'va_bni')
            ->assertJsonPath('data.status', Payment::STATUS_PENDING)
            ->assertJsonPath('data.va_number', '8808123456789012')
            ->assertJsonPath('data.is_paid', false);

        $this->assertSame(1, Payment::query()->forTenant($tenant->getKey())->pending()->count());
    }

    public function test_api_lists_payment_channels_with_active_provider(): void
    {
        $this->tenantWithInvoice();

        $this->getJson('/api/payment-channels')
            ->assertOk()
            ->assertJsonPath('provider', 'midtrans')
            ->assertJsonPath('data.0.value', 'qris')
            ->assertJsonCount(count(Payment::CHANNELS), 'data');
    }

    public function test_api_lists_only_payments_of_the_authenticated_tenant(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        Payment::factory()->forInvoice($invoice)->collectedBy($admin)->create([
            'payment_number' => 'PAY/202607/MTR-A/0001',
        ]);

        $otherTenant = Tenant::factory()->create();
        $otherCustomer = Customer::factory()->forTenant($otherTenant)->create();
        $otherInvoice = Invoice::factory()->forCustomer($otherCustomer)->period(2026, 7)->create();
        Payment::factory()->forInvoice($otherInvoice)->create(['payment_number' => 'PAY/202607/MTR-B/0001']);

        $this->getJson('/api/payments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.payment_number', 'PAY/202607/MTR-A/0001')
            ->assertJsonPath('data.0.customer.internet_number', 'budi01');
    }

    public function test_api_gateway_charge_is_forbidden_for_petugas(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create(['base_amount' => 150000]);

        Sanctum::actingAs(User::factory()->petugas()->forTenant($tenant)->create());

        $this->postJson("/api/invoices/{$invoice->getKey()}/charge", ['channel' => 'qris'])
            ->assertForbidden();
    }

    public function test_api_petugas_can_record_cash_payment(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $petugas = User::factory()->petugas()->forTenant($tenant)->create();
        Sanctum::actingAs($petugas);

        $this->postJson("/api/invoices/{$invoice->getKey()}/payments", [
            'method' => Payment::METHOD_CASH,
            'amount' => 150000,
        ])
            ->assertCreated()
            ->assertJsonPath('data.collector.id', $petugas->getKey());
    }

    public function test_api_cannot_record_payment_for_foreign_invoice(): void
    {
        $this->tenantWithInvoice();

        $otherTenant = Tenant::factory()->create();
        $otherCustomer = Customer::factory()->forTenant($otherTenant)->create();
        $foreign = Invoice::factory()->forCustomer($otherCustomer)->period(2026, 7)->create(['base_amount' => 150000]);

        $this->postJson("/api/invoices/{$foreign->getKey()}/payments", [
            'method' => Payment::METHOD_CASH,
            'amount' => 150000,
        ])->assertNotFound();
    }
}
