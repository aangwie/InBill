<?php

namespace Tests\Feature\Payments;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Webhook gateway: verifikasi signature + perubahan status real-time.
 *
 * Memakai driver Midtrans/Xendit yang sebenarnya (tanpa HTTP keluar) agar
 * logika verifikasi signature benar-benar diuji.
 */
class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{0: Payment, 1: Invoice}
     */
    protected function pendingPayment(string $provider = 'midtrans', string $channel = 'va_bca'): array
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->forTenant($tenant)->create(['name' => 'Budi Santoso']);

        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $payment = Payment::factory()->forInvoice($invoice)->gateway($channel, $provider)->create([
            'external_id' => 'PAY/202607/'.$tenant->code.'/0001',
            'amount' => 150000,
        ]);

        return [$payment, $invoice];
    }

    /**
     * @return array<string, mixed>
     */
    protected function midtransPayload(string $orderId, string $serverKey, string $status = 'settlement'): array
    {
        $statusCode = '200';
        $grossAmount = '150000.00';

        return [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey),
            'transaction_status' => $status,
            'transaction_id' => 'txn-123',
            'settlement_time' => '2026-07-05 10:00:00',
            'fraud_status' => 'accept',
        ];
    }

    public function test_midtrans_settlement_marks_payment_and_invoice_paid(): void
    {
        config(['services.payments.midtrans.server_key' => 'SB-Mid-server-TEST']);

        [$payment, $invoice] = $this->pendingPayment();

        $this->postJson('/api/webhooks/midtrans', $this->midtransPayload($payment->external_id, 'SB-Mid-server-TEST'))
            ->assertOk()
            ->assertJsonPath('code', 'processed')
            ->assertJsonPath('data.status', Payment::STATUS_PAID)
            ->assertJsonPath('data.invoice_status', Invoice::STATUS_PAID);

        $payment->refresh();
        $invoice->refresh();

        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('txn-123', $payment->external_reference);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(150000, (float) $invoice->paid_amount);
    }

    public function test_webhook_is_idempotent_when_delivered_twice(): void
    {
        config(['services.payments.midtrans.server_key' => 'SB-Mid-server-TEST']);

        [$payment, $invoice] = $this->pendingPayment();
        $payload = $this->midtransPayload($payment->external_id, 'SB-Mid-server-TEST');

        $this->postJson('/api/webhooks/midtrans', $payload)->assertOk();
        $this->postJson('/api/webhooks/midtrans', $payload)->assertOk();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertEquals(150000, (float) $invoice->paid_amount);
        $this->assertSame(1, Payment::query()->withoutTenantScope()->paid()->count());
    }

    public function test_invalid_signature_is_rejected_and_changes_nothing(): void
    {
        config(['services.payments.midtrans.server_key' => 'SB-Mid-server-TEST']);

        [$payment, $invoice] = $this->pendingPayment();

        $this->postJson('/api/webhooks/midtrans', $this->midtransPayload($payment->external_id, 'WRONG-KEY'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'invalid_signature');

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
    }

    public function test_unknown_order_is_ignored_with_200(): void
    {
        config(['services.payments.midtrans.server_key' => 'SB-Mid-server-TEST']);

        $this->postJson('/api/webhooks/midtrans', $this->midtransPayload('PAY/UNKNOWN/0001', 'SB-Mid-server-TEST'))
            ->assertOk()
            ->assertJsonPath('code', 'ignored');
    }

    public function test_expire_notification_marks_payment_expired(): void
    {
        config(['services.payments.midtrans.server_key' => 'SB-Mid-server-TEST']);

        [$payment, $invoice] = $this->pendingPayment();

        $this->postJson('/api/webhooks/midtrans', $this->midtransPayload($payment->external_id, 'SB-Mid-server-TEST', 'expire'))
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_EXPIRED);

        $this->assertSame(Payment::STATUS_EXPIRED, $payment->fresh()->status);
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);
    }

    public function test_unknown_provider_returns_404(): void
    {
        $this->postJson('/api/webhooks/duitku', [])->assertNotFound();
    }

    public function test_xendit_webhook_requires_valid_callback_token(): void
    {
        config(['services.payments.xendit.callback_token' => 'callback-token-rahasia']);

        [$payment, $invoice] = $this->pendingPayment('xendit', 'qris');

        $payload = [
            'external_id' => $payment->external_id,
            'status' => 'PAID',
            'paid_amount' => 150000,
            'id' => 'qr-123',
        ];

        $this->postJson('/api/webhooks/xendit', $payload, ['x-callback-token' => 'token-salah'])
            ->assertStatus(403);

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->fresh()->status);

        $this->postJson('/api/webhooks/xendit', $payload, ['x-callback-token' => 'callback-token-rahasia'])
            ->assertOk()
            ->assertJsonPath('code', 'processed');

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_pending_gateway_payments_are_expired_by_command(): void
    {
        [$payment] = $this->pendingPayment();

        $payment->forceFill(['expires_at' => now()->subHour()])->save();

        $this->artisan('payments:expire-pending')->assertExitCode(0);

        $this->assertSame(Payment::STATUS_EXPIRED, $payment->fresh()->status);
    }
}
