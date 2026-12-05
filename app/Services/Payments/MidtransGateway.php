<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Implementasi payment gateway Midtrans (Core API).
 *
 * Mendukung QRIS dan Virtual Account. Signature webhook diverifikasi memakai
 * SHA512(order_id + status_code + gross_amount + server_key) sesuai dokumentasi
 * Midtrans, sehingga notifikasi palsu tidak dapat mengubah status tagihan.
 */
class MidtransGateway implements PaymentGateway
{
    public function __construct(
        protected string $serverKey,
        protected string $clientKey,
        protected bool $production = false,
    ) {}

    public function name(): string
    {
        return Payment::PROVIDER_MIDTRANS;
    }

    public function createCharge(Invoice $invoice, Payment $payment): GatewayCharge
    {
        if ($this->serverKey === '') {
            throw PaymentGatewayException::notConfigured($this->name());
        }

        $amount = (int) round((float) $payment->amount);

        $payload = [
            'transaction_details' => [
                'order_id' => (string) $payment->external_id,
                'gross_amount' => $amount,
            ],
            'customer_details' => [
                'first_name' => (string) ($invoice->customer?->name ?? 'Pelanggan'),
                'phone' => (string) ($invoice->customer?->whatsapp ?? ''),
            ],
            'item_details' => [[
                'id' => (string) $invoice->invoice_number,
                'price' => $amount,
                'quantity' => 1,
                'name' => mb_substr('Tagihan '.$invoice->periodLabel(), 0, 50),
            ]],
        ];

        [$paymentType, $extra] = $this->mapChannel((string) $payment->channel);

        $payload['payment_type'] = $paymentType;
        $payload += $extra;

        try {
            $response = Http::withBasicAuth($this->serverKey, '')
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.payments.timeout', 15))
                ->post($this->baseUrl().'/v2/charge', $payload);
        } catch (ConnectionException|Throwable $e) {
            throw PaymentGatewayException::chargeFailed($this->name(), $e->getMessage());
        }

        $body = (array) $response->json();

        if ($response->failed() || (string) ($body['status_code'] ?? '500') !== '201') {
            throw PaymentGatewayException::chargeFailed(
                $this->name(),
                (string) ($body['status_message'] ?? 'HTTP '.$response->status())
            );
        }

        return new GatewayCharge(
            externalId: (string) ($body['order_id'] ?? $payment->external_id),
            status: GatewayNotification::STATUS_PENDING,
            vaNumber: $this->extractVaNumber($body),
            qrString: $this->extractQrString($body),
            paymentUrl: $this->extractPaymentUrl($body),
            expiresAt: $this->parseExpiry($body['expiry_time'] ?? null),
            reference: isset($body['transaction_id']) ? (string) $body['transaction_id'] : null,
            raw: $body,
        );
    }

    public function parseWebhook(Request $request): GatewayNotification
    {
        $payload = (array) $request->all();

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $signature === '') {
            throw PaymentGatewayException::invalidSignature($this->name());
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$this->serverKey);

        if (! hash_equals($expected, $signature)) {
            throw PaymentGatewayException::invalidSignature($this->name());
        }

        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        $status = match ($transactionStatus) {
            'capture' => $fraudStatus === 'challenge'
                ? GatewayNotification::STATUS_PENDING
                : GatewayNotification::STATUS_PAID,
            'settlement' => GatewayNotification::STATUS_PAID,
            'pending' => GatewayNotification::STATUS_PENDING,
            'expire' => GatewayNotification::STATUS_EXPIRED,
            'cancel', 'deny', 'failure' => GatewayNotification::STATUS_FAILED,
            'refund', 'partial_refund' => GatewayNotification::STATUS_REFUNDED,
            default => GatewayNotification::STATUS_PENDING,
        };

        return new GatewayNotification(
            externalId: $orderId,
            status: $status,
            amount: $grossAmount !== '' ? (float) $grossAmount : null,
            paidAt: $this->parsePaidAt($payload),
            reference: isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
            raw: $payload,
        );
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function mapChannel(string $channel): array
    {
        if ($channel === 'qris') {
            return ['qris', ['qris' => ['acquirer' => 'gopay']]];
        }

        $bank = str_replace('va_', '', $channel) ?: 'bca';

        return ['bank_transfer', ['bank_transfer' => ['bank' => $bank]]];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function extractVaNumber(array $body): ?string
    {
        $vaNumbers = $body['va_numbers'] ?? null;

        if (is_array($vaNumbers) && isset($vaNumbers[0]['va_number'])) {
            return (string) $vaNumbers[0]['va_number'];
        }

        if (isset($body['permata_va_number'])) {
            return (string) $body['permata_va_number'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function extractQrString(array $body): ?string
    {
        if (isset($body['qr_string'])) {
            return (string) $body['qr_string'];
        }

        foreach ((array) ($body['actions'] ?? []) as $action) {
            if (($action['name'] ?? null) === 'generate-qr-code' && isset($action['url'])) {
                return (string) $action['url'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function extractPaymentUrl(array $body): ?string
    {
        foreach ((array) ($body['actions'] ?? []) as $action) {
            if (in_array($action['name'] ?? null, ['deeplink-redirect', 'generate-qr-code'], true)) {
                return (string) ($action['url'] ?? '');
            }
        }

        return null;
    }

    protected function parseExpiry(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function parsePaidAt(array $payload): ?Carbon
    {
        foreach (['settlement_time', 'transaction_time'] as $key) {
            if (! empty($payload[$key]) && is_string($payload[$key])) {
                try {
                    return Carbon::parse($payload[$key]);
                } catch (Throwable) {
                    continue;
                }
            }
        }

        return now();
    }

    protected function baseUrl(): string
    {
        return $this->production
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }
}
