<?php

namespace Tests\Feature\WhatsApp;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsAppSession;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWhatsAppGateway;
use Tests\Support\InteractsWithWhatsApp;
use Tests\TestCase;

/**
 * Notifikasi WhatsApp: ucapan lunas setelah pembayaran, pengingat manual dari
 * halaman tagihan, dan pengingat saat status lunas dibatalkan.
 */
class WhatsAppNotificationTest extends TestCase
{
    use InteractsWithWhatsApp, RefreshDatabase;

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
            'whatsapp' => '081234567890',
        ]);

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        return [$tenant, $admin, $invoice];
    }

    protected function connectedSession(Tenant $tenant, array $attributes = []): WhatsAppSession
    {
        return WhatsAppSession::factory()->forTenant($tenant)->connected()->create($attributes);
    }

    public function test_paid_notification_is_sent_after_a_manual_payment(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $gateway->messages);
        $this->assertSame('6281234567890', $gateway->lastPhone());
        $this->assertStringContainsString('sudah kami terima', (string) $gateway->lastMessage());
        $this->assertStringContainsString('Budi Santoso', (string) $gateway->lastMessage());
        $this->assertSame('mitra-'.$tenant->getKey(), $gateway->messages[0]['session']);
    }

    public function test_paid_notification_is_skipped_when_the_session_is_disconnected(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        WhatsAppSession::factory()->forTenant($tenant)->create();
        $gateway = $this->fakeWhatsApp();

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame([], $gateway->messages);
    }

    public function test_paid_notification_is_skipped_when_disabled_by_the_tenant(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant, ['notify_on_paid' => false]);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame([], $gateway->messages);
    }

    public function test_paid_notification_is_skipped_when_the_customer_has_no_phone(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $invoice->customer->forceFill(['whatsapp' => null])->save();

        $this->connectedSession($tenant);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.payments.store', $invoice), [
                'method' => Payment::METHOD_CASH,
                'amount' => 150000,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $gateway->messages);
    }

    public function test_manual_reminder_is_sent_from_the_invoice_page(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.reminder', $invoice))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $gateway->messages);
        $this->assertSame('6281234567890', $gateway->lastPhone());
        $this->assertStringContainsString('Budi Santoso', (string) $gateway->lastMessage());
        $this->assertStringContainsString('belum kami terima', (string) $gateway->lastMessage());
    }

    public function test_reminder_is_rejected_for_a_paid_invoice(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $invoice->forceFill([
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
        ])->save();

        $this->connectedSession($tenant);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.reminder', $invoice))
            ->assertSessionHasErrors('invoice');

        $this->assertSame([], $gateway->messages);
    }

    public function test_reminder_requires_a_connected_session(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        WhatsAppSession::factory()->forTenant($tenant)->create();
        $this->fakeWhatsApp();

        $this->actingAs($admin)
            ->post(route('admin.invoices.reminder', $invoice))
            ->assertSessionHasErrors('invoice');

        $this->assertSame([], $this->whatsapp->messages);
    }

    public function test_reminder_reports_failure_when_the_gateway_is_down(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant);

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());
        $gateway->failWith = 'connection refused';

        $this->actingAs($admin)
            ->post(route('admin.invoices.reminder', $invoice))
            ->assertSessionHasErrors('invoice');
    }

    public function test_revert_paid_returns_the_invoice_to_unpaid_and_archives_payments(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $payment = Payment::factory()->forInvoice($invoice)->cash()->create(['amount' => 150000]);

        $invoice->forceFill([
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
        ])->save();

        $this->connectedSession($tenant);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.revert', $invoice))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertEquals(0, (float) $invoice->paid_amount);
        $this->assertNull($invoice->paid_at);
        $this->assertTrue(Payment::withTrashed()->findOrFail($payment->getKey())->trashed());

        // notify_on_unpaid bawaan mitra = false â†’ tidak ada pengingat otomatis.
        $this->assertSame([], $gateway->messages);
    }

    public function test_revert_paid_sends_the_unpaid_template_when_enabled(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        Payment::factory()->forInvoice($invoice)->cash()->create(['amount' => 150000]);

        $invoice->forceFill([
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
        ])->save();

        $this->connectedSession($tenant, ['notify_on_unpaid' => true]);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.revert', $invoice))
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $gateway->messages);
        $this->assertStringContainsString('belum kami terima', (string) $gateway->lastMessage());
    }

    public function test_revert_is_rejected_for_an_invoice_that_is_not_paid(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant);
        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.revert', $invoice))
            ->assertSessionHasErrors('invoice');

        $this->assertSame([], $gateway->messages);
    }

    public function test_tenant_template_is_rendered_with_invoice_placeholders(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant, [
            'unpaid_template' => 'Halo {nama} ({nomor}) periode {periode}: {nominal} jatuh tempo {jatuh_tempo} dari {mitra}.',
        ]);

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.invoices.reminder', $invoice))
            ->assertSessionHasNoErrors();

        $message = (string) $gateway->lastMessage();

        $this->assertStringContainsString(
            'Budi Santoso ('.$invoice->customer->internet_number.')',
            $message
        );
        $this->assertStringContainsString('Juli 2026', $message);
        $this->assertStringContainsString('Rp 150.000', $message);
        $this->assertStringContainsString($tenant->name, $message);
        $this->assertStringNotContainsString('{nama}', $message);
    }

    public function test_invoice_page_shows_the_reminder_action_when_whatsapp_is_connected(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $this->connectedSession($tenant);

        $this->actingAs($admin)
            ->get(route('admin.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Kirim Pengingat WhatsApp')
            ->assertDontSee('Batalkan Status Lunas');
    }

    public function test_invoice_page_shows_the_revert_action_for_a_paid_invoice(): void
    {
        [$tenant, $admin, $invoice] = $this->tenantWithInvoice();

        $invoice->forceFill([
            'status' => Invoice::STATUS_PAID,
            'paid_amount' => 150000,
            'paid_at' => now(),
        ])->save();

        $this->connectedSession($tenant);

        $this->actingAs($admin)
            ->get(route('admin.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Batalkan Status Lunas')
            ->assertDontSee('Kirim Pengingat WhatsApp');
    }
}
