<?php

namespace Tests\Feature\Billing;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\Billing\InvoiceGenerator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected InvoiceGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->generator = app(InvoiceGenerator::class);
    }

    protected function tenant(array $settings = []): Tenant
    {
        return Tenant::factory()->create([
            'settings' => array_merge(['billing_due_day' => 1], $settings),
        ]);
    }

    protected function customer(Tenant $tenant, array $attributes = []): Customer
    {
        return Customer::factory()->forTenant($tenant)->create(array_merge([
            'monthly_fee' => 150000,
        ], $attributes));
    }

    public function test_generates_invoice_for_active_customers(): void
    {
        $tenant = $this->tenant();
        $customer = $this->customer($tenant);

        $result = $this->generator->forTenant($tenant, 2026, 7);

        $this->assertSame(1, $result->created);
        $this->assertSame(0, $result->failed);

        $invoice = Invoice::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame($customer->getKey(), $invoice->customer_id);
        $this->assertSame(7, $invoice->period_month);
        $this->assertSame(2026, $invoice->period_year);
        $this->assertEquals(150000, (float) $invoice->base_amount);
        $this->assertEquals(0, (float) $invoice->arrears_amount);
        $this->assertEquals(150000, (float) $invoice->total_amount);
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
    }

    public function test_isolated_customers_are_still_billed_but_inactive_are_not(): void
    {
        $tenant = $this->tenant();

        $this->customer($tenant, ['status' => Customer::STATUS_ACTIVE]);
        $this->customer($tenant, ['status' => Customer::STATUS_ISOLATED]);
        $this->customer($tenant, ['status' => Customer::STATUS_INACTIVE]);
        $this->customer($tenant, ['status' => Customer::STATUS_STOPPED]);

        $result = $this->generator->forTenant($tenant, 2026, 7);

        $this->assertSame(2, $result->created);
        $this->assertSame(2, Invoice::query()->forTenant($tenant->getKey())->count());
    }

    public function test_include_inactive_option_bills_inactive_customers(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant, ['status' => Customer::STATUS_INACTIVE]);

        $result = $this->generator->forTenant($tenant, 2026, 7, includeInactive: true);

        $this->assertSame(1, $result->created);
    }

    public function test_customers_without_monthly_fee_are_skipped(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant, ['monthly_fee' => 0]);

        $result = $this->generator->forTenant($tenant, 2026, 7);

        $this->assertSame(0, $result->created);
        $this->assertSame(0, Invoice::query()->forTenant($tenant->getKey())->count());
    }

    public function test_generation_is_idempotent_for_the_same_period(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant);

        $this->generator->forTenant($tenant, 2026, 7);
        $result = $this->generator->forTenant($tenant, 2026, 7);

        $this->assertSame(0, $result->created);
        $this->assertSame(1, $result->skipped);
        $this->assertSame(1, Invoice::query()->forTenant($tenant->getKey())->count());
    }

    public function test_invoice_numbers_are_sequential_per_tenant_and_period(): void
    {
        $tenant = $this->tenant(['billing_due_day' => 1]);
        $this->customer($tenant);
        $this->customer($tenant);

        $this->generator->forTenant($tenant, 2026, 7);

        $numbers = Invoice::query()->forTenant($tenant->getKey())
            ->orderBy('id')->pluck('invoice_number')->all();

        $this->assertSame([
            'INV/202607/'.$tenant->code.'/0001',
            'INV/202607/'.$tenant->code.'/0002',
        ], $numbers);
    }
}
