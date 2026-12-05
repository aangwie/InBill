<?php

namespace Tests\Support;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\GatewayCharge;
use App\Services\Payments\GatewayNotification;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Payment gateway palsu: mencatat permintaan charge dan mengembalikan respons
 * yang sudah disiapkan pengujian, tanpa panggilan HTTP keluar.
 */
class FakePaymentGateway implements PaymentGateway
{
    public string $driver = Payment::PROVIDER_MIDTRANS;

    /**
     * Daftar charge yang dibuat (untuk asersi).
     *
     * @var list<array{invoice: int, payment: int, channel: string, amount: float}>
     */
    public array $charges = [];

    public ?string $failWith = null;

    public ?GatewayNotification $notification = null;

    public ?string $webhookFailWith = null;

    public function __construct(protected ?string $name = null)
    {
        $this->driver = $name ?? Payment::PROVIDER_MIDTRANS;
    }

    public function name(): string
    {
        return $this->driver;
    }

    public function createCharge(Invoice $invoice, Payment $payment): GatewayCharge
    {
        if ($this->failWith !== null) {
            throw PaymentGatewayException::chargeFailed($this->name(), $this->failWith);
        }

        $this->charges[] = [
            'invoice' => (int) $invoice->getKey(),
            'payment' => (int) $payment->getKey(),
            'channel' => (string) $payment->channel,
            'amount' => (float) $payment->amount,
        ];

        return new GatewayCharge(
            externalId: (string) $payment->external_id,
            status: GatewayNotification::STATUS_PENDING,
            vaNumber: $payment->channel === 'qris' ? null : '8808123456789012',
            qrString: $payment->channel === 'qris' ? '00020101021226670016COM.EXAMPLE.WWW' : null,
            paymentUrl: $payment->channel === 'qris' ? 'https://gateway.test/qr/abc' : null,
            expiresAt: Carbon::now()->addHours(24),
            reference: 'ref-'.$payment->getKey(),
            raw: ['fake' => true],
        );
    }

    public function parseWebhook(Request $request): GatewayNotification
    {
        if ($this->webhookFailWith !== null) {
            throw PaymentGatewayException::invalidSignature($this->name());
        }

        return $this->notification ?? new GatewayNotification(
            externalId: (string) $request->input('external_id', ''),
            status: GatewayNotification::STATUS_PAID,
            amount: $request->filled('amount') ? (float) $request->input('amount') : null,
            paidAt: now(),
            raw: (array) $request->all(),
        );
    }
}
