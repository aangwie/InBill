<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceApiTest extends TestCase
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
        $tenant = Tenant::factory()->create(['settings' => ['billing_due_day' => $dueDay]]);
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create([
            'name' => 'Budi Santoso',
            'monthly_fee' => 150000,
        ]);

        Sanctum::actingAs($admin);

        return [$tenant, $admin, $customer];
    }

    public function test_api_lists_only_invoices_of_the_authenticated_tenant(): void
    {
        [$tenant, , $customer] = $this->tenantWithAdmin();

        Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'arrears_amount' => 50000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $otherTenant = Tenant::factory()->create();
        $otherCustomer = Customer::factory()->forTenant($otherTenant)->create();
        Invoice::factory()->forCustomer($otherCustomer)->period(2026, 7)->create();

        $this->getJson('/api/invoices?year=2026&month=7')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer.internet_number', $customer->internet_number)
            ->assertJsonPath('data.0.period.label', 'Juli 2026')
            ->assertJsonPath('data.0.base_amount', 150000)
            ->assertJsonPath('data.0.arrears_amount', 50000)
            ->assertJsonPath('data.0.total_amount', 200000)
            ->assertJsonPath('data.0.status', 'unpaid');
    }

    public function test_api_can_generate_invoices_for_a_period(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $this->postJson('/api/invoices/generate', [
            'period_month' => 7,
            'period_year' => 2026,
        ])
            ->assertCreated()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.total_amount', 150000);

        $this->assertSame(1, Invoice::query()->forTenant($tenant->getKey())->count());
    }

    public function test_api_can_mark_an_invoice_paid(): void
    {
        [, , $customer] = $this->tenantWithAdmin();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
        ]);

        $this->postJson("/api/invoices/{$invoice->getKey()}/pay")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.is_paid', true);

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_api_returns_422_when_paying_an_already_paid_invoice(): void
    {
        [, , $customer] = $this->tenantWithAdmin();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
        ]);
        $invoice->markPaid();

        $this->postJson("/api/invoices/{$invoice->getKey()}/pay")
            ->assertStatus(422)
            ->assertJsonPath('code', 'already_paid');
    }

    public function test_api_arrears_report_returns_customer_breakdown(): void
    {
        [, , $customer] = $this->tenantWithAdmin();

        $this->travelTo(Carbon::parse('2026-07-15 10:00:00'));

        $this->postJson('/api/invoices/generate', [
            'period_month' => 6,
            'period_year' => 2026,
        ])->assertCreated();

        $this->postJson('/api/invoices/generate', [
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertCreated();

        $this->getJson('/api/arrears')
            ->assertOk()
            ->assertJsonPath('summary.customers', 1)
            ->assertJsonPath('summary.total_amount', 150000)
            ->assertJsonPath('data.0.internet_number', $customer->internet_number);
    }

    public function test_api_cannot_show_invoice_of_another_tenant(): void
    {
        $this->tenantWithAdmin();

        $otherTenant = Tenant::factory()->create();
        $otherCustomer = Customer::factory()->forTenant($otherTenant)->create();
        $foreign = Invoice::factory()->forCustomer($otherCustomer)->period(2026, 7)->create();

        $this->getJson("/api/invoices/{$foreign->getKey()}")->assertNotFound();
    }

    public function test_api_generate_is_forbidden_for_petugas(): void
    {
        $tenant = Tenant::factory()->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        Sanctum::actingAs($petugas);

        $this->postJson('/api/invoices/generate', [
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertForbidden();
    }
}
