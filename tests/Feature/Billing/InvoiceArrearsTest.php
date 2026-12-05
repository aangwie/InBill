<?php

namespace Tests\Feature\Billing;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\Billing\ArrearsService;
use App\Services\Billing\InvoiceGenerator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fokus: logika akumulasi tunggakan (inti perhitungan finansial).
 */
class InvoiceArrearsTest extends TestCase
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

    protected function customer(Tenant $tenant, float $fee = 150000): Customer
    {
        return Customer::factory()->forTenant($tenant)->create(['monthly_fee' => $fee]);
    }

    protected function invoiceFor(Tenant $tenant, int $year, int $month): Invoice
    {
        return Invoice::query()
            ->forTenant($tenant->getKey())
            ->period($year, $month)
            ->firstOrFail();
    }

    public function test_unpaid_previous_invoice_becomes_arrears_on_the_next_invoice(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant);

        $this->generator->forTenant($tenant, 2026, 6);
        $this->generator->forTenant($tenant, 2026, 7);

        $july = $this->invoiceFor($tenant, 2026, 7);

        $this->assertEquals(150000, (float) $july->base_amount);
        $this->assertEquals(150000, (float) $july->arrears_amount);
        $this->assertEquals(300000, (float) $july->total_amount);
    }

    public function test_paid_previous_invoice_does_not_become_arrears(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant);

        $this->generator->forTenant($tenant, 2026, 6);
        $this->invoiceFor($tenant, 2026, 6)->markPaid();

        $this->generator->forTenant($tenant, 2026, 7);
        $july = $this->invoiceFor($tenant, 2026, 7);

        $this->assertEquals(0, (float) $july->arrears_amount);
        $this->assertEquals(150000, (float) $july->total_amount);
    }

    public function test_arrears_accumulate_across_months_without_double_counting(): void
    {
        $tenant = $this->tenant();
        $customer = $this->customer($tenant);

        // Juni: 150.000 belum dibayar.
        $this->generator->forTenant($tenant, 2026, 6);

        // Juli: 150.000 + tunggakan 150.000 = 300.000, Juni diserap ke Juli.
        $this->generator->forTenant($tenant, 2026, 7);
        $july = $this->invoiceFor($tenant, 2026, 7);

        $this->assertEquals(300000, (float) $july->total_amount);
        $this->assertNotNull($this->invoiceFor($tenant, 2026, 6)->carried_into_invoice_id);

        // Agustus: 150.000 + tunggakan 300.000 = 450.000.
        $this->generator->forTenant($tenant, 2026, 8);
        $august = $this->invoiceFor($tenant, 2026, 8);

        $this->assertEquals(150000, (float) $august->base_amount);
        $this->assertEquals(300000, (float) $august->arrears_amount);
        $this->assertEquals(450000, (float) $august->total_amount);

        // Tanpa filter "carried", nominal akan terhitung tiga kali (900.000).
        $naive = (float) Invoice::query()->forTenant($tenant->getKey())->open()
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as o')
            ->value('o');

        $this->assertEquals(900000, $naive);

        // Dengan scope outstanding hanya 450.000 yang benar-benar terutang.
        $outstanding = (float) Invoice::query()->forTenant($tenant->getKey())->outstanding()
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as o')
            ->value('o');

        $this->assertEquals(450000, $outstanding);
        $this->assertSame(1, Invoice::query()->forTenant($tenant->getKey())->outstanding()->count());
    }

    public function test_arrears_service_totals_the_absorbed_debt(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant);

        $this->generator->forTenant($tenant, 2026, 6);
        $this->generator->forTenant($tenant, 2026, 7);

        $service = app(ArrearsService::class);

        $this->assertEquals(150000, $service->totalForTenant($tenant->getKey(), 2026, 7));

        $rows = $service->reportForTenant($tenant->getKey(), 2026, 7);

        $this->assertCount(1, $rows);
        $this->assertEquals(150000, $rows->first()['amount']);
    }

    public function test_arrears_are_calculated_per_customer_in_a_mixed_scenario(): void
    {
        $tenant = $this->tenant();

        $paidCustomer = $this->customer($tenant, 150000);
        $unpaidCustomer = $this->customer($tenant, 200000);
        $smallCustomer = $this->customer($tenant, 5000);

        $this->generator->forTenant($tenant, 2026, 6);

        // Hanya pelanggan pertama yang melunasi tagihan Juni.
        Invoice::query()
            ->forTenant($tenant->getKey())
            ->period(2026, 6)
            ->where('customer_id', $paidCustomer->getKey())
            ->firstOrFail()
            ->markPaid();

        $result = $this->generator->forTenant($tenant, 2026, 7);

        // 150.000 + 200.000 + 5.000 = 355.000 tagihan berjalan
        // tunggakan hanya dari dua pelanggan yang belum bayar = 205.000
        $this->assertEquals(205000, $result->arrearsAmount);
        $this->assertEquals(560000, $result->totalAmount);

        $this->assertEquals(0, (float) $this->julyInvoiceFor($tenant, $paidCustomer)->arrears_amount);
        $this->assertEquals(200000, (float) $this->julyInvoiceFor($tenant, $unpaidCustomer)->arrears_amount);
        $this->assertEquals(5000, (float) $this->julyInvoiceFor($tenant, $smallCustomer)->arrears_amount);

        // Tidak ada invoice Juni yang masih dihitung sebagai tunggakan terpisah.
        $this->assertSame(
            3,
            Invoice::query()->forTenant($tenant->getKey())->outstanding()->count()
        );
        $this->assertEquals(560000, (float) Invoice::query()
            ->forTenant($tenant->getKey())
            ->outstanding()
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as o')
            ->value('o'));
    }

    protected function julyInvoiceFor(Tenant $tenant, Customer $customer): Invoice
    {
        return Invoice::query()
            ->forTenant($tenant->getKey())
            ->period(2026, 7)
            ->where('customer_id', $customer->getKey())
            ->firstOrFail();
    }

    public function test_arrears_are_not_double_counted_when_reference_period_is_later(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant);

        // Juni & Juli 2026 dibuat; Juli menyerap tunggakan Juni.
        $this->generator->forTenant($tenant, 2026, 6);
        $this->generator->forTenant($tenant, 2026, 7);

        $service = app(ArrearsService::class);

        // Acuan Desember 2026: utang sebenarnya hanya total Juli (300.000).
        // Tanpa pembatasan periode, arrears_amount Juli akan terhitung lagi
        // sehingga hasilnya salah menjadi 450.000.
        $this->assertEquals(300000, $service->totalForTenant($tenant->getKey(), 2026, 12));

        $rows = $service->reportForTenant($tenant->getKey(), 2026, 12);

        $this->assertCount(1, $rows);
        $this->assertEquals(300000, $rows->first()['amount']);
    }

    public function test_arrears_report_is_empty_when_everything_is_paid(): void
    {
        $tenant = $this->tenant();
        $this->customer($tenant);

        $this->generator->forTenant($tenant, 2026, 6);
        $this->invoiceFor($tenant, 2026, 6)->markPaid();

        $service = app(ArrearsService::class);

        $this->assertEquals(0, $service->totalForTenant($tenant->getKey(), 2026, 7));
        $this->assertCount(0, $service->reportForTenant($tenant->getKey(), 2026, 7));
    }
}
