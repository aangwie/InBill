<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Halaman publik "Cek Status Pembayaran".
 *
 * Pengunjung tanpa login memasukkan nomor internet + bulan + tahun, lalu
 * melihat status tagihannya dan mengunduh kwitansi PDF bila sudah lunas.
 */
class PublicPaymentStatusTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Tenant, 1: Customer}
     */
    protected function tenantWithCustomer(array $attributes = []): array
    {
        $tenant = Tenant::factory()->create(['name' => 'Netindo']);

        $customer = Customer::factory()->forTenant($tenant)->create(array_merge([
            'name' => 'Budi Santoso',
        ], $attributes));

        return [$tenant, $customer];
    }

    public function test_home_page_shows_the_lookup_form_and_login_button(): void
    {
        $response = $this->get(route('home'))->assertOk();

        $response->assertSee('Cek Status Pembayaran')
            ->assertSee('Nomor Internet')
            ->assertSee('Bulan Pembayaran')
            ->assertSee('Tahun Pembayaran')
            ->assertSee('Masuk')
            ->assertSee(route('login'), false);

        // Bulan & tahun tersedia sebagai pilihan.
        $this->assertSame(Invoice::MONTHS, $response->viewData('months'));
        $this->assertNotEmpty($response->viewData('years'));
        $this->assertNull($response->viewData('result'));
    }

    public function test_paid_invoice_shows_the_receipt_download_link(): void
    {
        [$tenant, $customer] = $this->tenantWithCustomer();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->paid()->create([
            'base_amount' => 150000,
        ]);

        $response = $this->post(route('public.check'), [
            'internet_number' => $customer->internet_number,
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertOk();

        $result = $response->viewData('result');

        $this->assertTrue($result->isPaid());
        $this->assertTrue($invoice->is($result->invoice));
        $this->assertEquals(150000, $response->viewData('paidTotal'));

        $response->assertSee('Tagihan Sudah Lunas')
            ->assertSee($invoice->invoice_number)
            ->assertSee('Buka Kwitansi PDF')
            ->assertSee('Unduh PDF');

        // Tautan PDF harus berupa URL bertanda tangan.
        $receiptUrl = $response->viewData('receiptUrl');
        $this->assertNotNull($receiptUrl);
        $this->assertStringContainsString('signature=', $receiptUrl);
    }

    public function test_receipt_pdf_is_generated_for_a_paid_invoice(): void
    {
        [$tenant, $customer] = $this->tenantWithCustomer();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->paid()->create([
            'base_amount' => 150000,
        ]);

        Payment::factory()->forInvoice($invoice)->cash()->create(['amount' => 150000]);

        $url = URL::temporarySignedRoute('public.receipt', now()->addHour(), [
            'invoice' => $invoice->getKey(),
        ]);

        $response = $this->get($url);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('inline;', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('kwitansi-INV-', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('content-disposition'));

        // PDF asli diawali tanda %PDF.
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertStringContainsString('/Type /Catalog', (string) $response->getContent());
    }

    public function test_unpaid_invoice_shows_the_remaining_amount_without_receipt(): void
    {
        [, $customer] = $this->tenantWithCustomer();

        Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 200000,
            'status' => Invoice::STATUS_UNPAID,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $response = $this->post(route('public.check'), [
            'internet_number' => $customer->internet_number,
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertOk();

        $this->assertTrue($response->viewData('result')->isUnpaid());
        $this->assertNull($response->viewData('receiptUrl'));

        $response->assertSee('Tagihan Belum Dibayar')
            ->assertSee('Rp 200.000')
            ->assertDontSee('Buka Kwitansi PDF');
    }

    public function test_unknown_internet_number_is_reported(): void
    {
        $response = $this->post(route('public.check'), [
            'internet_number' => '99999999999',
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertOk();

        $this->assertSame('not_found', $response->viewData('result')->status);

        $response->assertSee('Nomor internet tidak ditemukan');
    }

    public function test_period_without_an_invoice_is_reported(): void
    {
        [, $customer] = $this->tenantWithCustomer();

        Invoice::factory()->forCustomer($customer)->period(2026, 6)->create();

        $response = $this->post(route('public.check'), [
            'internet_number' => $customer->internet_number,
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertOk();

        $this->assertSame('missing', $response->viewData('result')->status);

        $response->assertSee('Belum ada tagihan untuk periode ini')
            ->assertSee('Budi Santoso');
    }

    public function test_number_with_spaces_is_accepted(): void
    {
        [, $customer] = $this->tenantWithCustomer();

        Invoice::factory()->forCustomer($customer)->period(2026, 7)->paid()->create();

        // Pelanggan boleh menulis nomor dengan spasi (mis. "001 00000042").
        $spaced = substr($customer->internet_number, 0, 3).' '.substr($customer->internet_number, 3);

        $response = $this->post(route('public.check'), [
            'internet_number' => $spaced,
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertOk();

        $this->assertTrue($response->viewData('result')->isPaid());
    }

    /**
     * Nomor internet unik global: percobaan memakai nomor mitra lain ditolak
     * oleh pengaman database (index unik `customers_internet_number_unique`).
     */
    public function test_internet_number_cannot_be_duplicated_across_tenants(): void
    {
        [, $customerA] = $this->tenantWithCustomer();
        [, $customerB] = $this->tenantWithCustomer();

        $this->expectException(UniqueConstraintViolationException::class);

        // Bypass aturan aplikasi untuk membuktikan database ikut menjaga.
        $customerB->forceFill(['internet_number' => $customerA->internet_number])->save();
    }

    public function test_lookup_validates_the_required_fields(): void
    {
        $this->post(route('public.check'), [])
            ->assertSessionHasErrors(['internet_number', 'period_month', 'period_year']);

        $this->post(route('public.check'), [
            'period_month' => 13,
            'period_year' => 1900,
        ])->assertSessionHasErrors(['period_month', 'period_year']);
    }

    public function test_lookup_does_not_require_login(): void
    {
        [, $customer] = $this->tenantWithCustomer();

        // Tanpa actingAs: halaman tetap dapat diakses (guest).
        $this->assertGuest();

        $this->get(route('home'))->assertOk();

        $this->post(route('public.check'), [
            'internet_number' => $customer->internet_number,
            'period_month' => 7,
            'period_year' => 2026,
        ])->assertOk();
    }

    public function test_receipt_requires_a_valid_signature(): void
    {
        [, $customer] = $this->tenantWithCustomer();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->paid()->create();

        $this->get(route('public.receipt', ['invoice' => $invoice->getKey()]))
            ->assertForbidden();
    }

    public function test_receipt_is_not_available_for_an_unpaid_invoice(): void
    {
        [, $customer] = $this->tenantWithCustomer();

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $url = URL::temporarySignedRoute('public.receipt', now()->addHour(), [
            'invoice' => $invoice->getKey(),
        ]);

        $this->get($url)->assertNotFound();
    }
}
