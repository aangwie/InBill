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
 * Implementasi payment gateway Xendit.
 *
 * Mendukung QRIS dan Virtual Account. Webhook diverifikasi lewat header
 * `x-callback-token` yang harus sama dengan callback token pada dashboard
 * Xendit, sehingga endpoint webhook tidak dapat dipalsukan pihak lain.
 */
class XenditGateway implements PaymentGateway
{
    public function __construct(
        protected string $secretKey,
        protected string $callbackToken,
        protected bool $production = false,
    ) {}

    public function name(): string
    {
        return Payment::PROVIDER_XENDIT;
    }

    public function createCharge(Invoice $invoice, Payment $payment): GatewayCharge
    {
        if ($this->secretKey === '') {
            throw PaymentGatewayException::notConfigured($this->name());
        }

        $amount = (int) round((float) $payment->amount);
        $channel = (string) $payment->channel;

        try {
            return $channel === 'qris'
                ? $this->createQrCode($invoice, $payment, $amount)
                : $this->createVirtualAccount($invoice, $payment, $amount, $channel);
        } catch (PaymentGatewayException $e) {
            throw $e;
        } catch (ConnectionException|Throwable $e) {
            throw PaymentGatewayException::chargeFailed($this->name(), $e->getMessage());
        }
    }

    public function parseWebhook(Request $request): GatewayNotification
    {
        $token = (string) $request->header('x-callback-token', '');

        if ($this->callbackToken === '' || ! hash_equals($this->callbackToken, $token)) {
            throw PaymentGatewayException::invalidSignature($this->name());
        }

        $payload = (array) $request->all();

        $externalId = (string) ($payload['external_id'] ?? '');

        if ($externalId === '') {
            throw PaymentGatewayException::invalidSignature($this->name());
        }

        $rawStatus = strtoupper((string) ($payload['status'] ?? 'PENDING'));

        $status = match ($rawStatus) {
            'PAID', 'SUCCEEDED', 'SETTLED', 'COMPLETED', 'CAPTURED' => GatewayNotification::STATUS_PAID,
            'EXPIRED' => GatewayNotification::STATUS_EXPIRED,
            'FAILED', 'VOIDED', 'CANCELLED' => GatewayNotification::STATUS_FAILED,
            'REFUNDED' => GatewayNotification::STATUS_REFUNDED,
            default => GatewayNotification::STATUS_PENDING,
        };

        $amount = $payload['paid_amount']
            ?? $payload['amount']
            ?? $payload['expected_amount']
            ?? null;

        return new GatewayNotification(
            externalId: $externalId,
            status: $status,
            amount: is_numeric($amount) ? (float) $amount : null,
            paidAt: $this->parsePaidAt($payload),
            reference: isset($payload['id']) ? (string) $payload['id'] : null,
            raw: $payload,
        );
    }

    /**
     * @throws PaymentGatewayException
     */
    protected function createQrCode(Invoice $invoice, Payment $payment, int $amount): GatewayCharge
    {
        $body = $this->post('/qr_codes', [
            'external_id' => (string) $payment->external_id,
            'type' => 'DYNAMIC',
            'amount' => $amount,
            'callback_url' => $this->callbackUrl(),
        ]);

        if (! isset($body['qr_string'])) {
            throw PaymentGatewayException::chargeFailed($this->name(), 'qr_string tidak ada pada respons');
        }

        return new GatewayCharge(
            externalId: (string) ($body['external_id'] ?? $payment->external_id),
            status: GatewayNotification::STATUS_PENDING,
            qrString: (string) $body['qr_string'],
            expiresAt: $this->parseExpiry($body['expires_at'] ?? null),
            reference: isset($body['id']) ? (string) $body['id'] : null,
            raw: $body,
        );
    }

    /**
     * @throws PaymentGatewayException
     */
    protected function createVirtualAccount(Invoice $invoice, Payment $payment, int $amount, string $channel): GatewayCharge
    {
        $bank = strtoupper(str_replace('va_', '', $channel) ?: 'BCA');

        $body = $this->post('/callback_virtual_accounts', [
            'external_id' => (string) $payment->external_id,
            'bank_code' => $bank,
            'name' => mb_substr((string) ($invoice->customer?->name ?? 'Pelanggan'), 0, 100),
            'expected_amount' => $amount,
            'is_closed' => true,
            'is_single_use' => true,
            'expiration_date' => now()->addDay()->toIso8601String(),
        ]);

        if (! isset($body['account_number'])) {
            throw PaymentGatewayException::chargeFailed($this->name(), 'account_number tidak ada pada respons');
        }

        return new GatewayCharge(
            externalId: (string) ($body['external_id'] ?? $payment->external_id),
            status: GatewayNotification::STATUS_PENDING,
            vaNumber: (string) $body['account_number'],
            expiresAt: $this->parseExpiry($body['expiration_date'] ?? null),
            reference: isset($body['id']) ? (string) $body['id'] : null,
            raw: $body,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayException
     */
    protected function post(string $path, array $payload): array
    {
        $response = Http::withBasicAuth($this->secretKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.payments.timeout', 15))
            ->post($this->baseUrl().$path, $payload);

        $body = (array) $response->json();

        if ($response->failed()) {
            throw PaymentGatewayException::chargeFailed(
                $this->name(),
                (string) ($body['message'] ?? $body['error_code'] ?? 'HTTP '.$response->status())
            );
        }

        return $body;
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
        foreach (['paid_at', 'updated', 'created'] as $key) {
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

    protected function callbackUrl(): string
    {
        return url('/api/webhooks/'.Payment::PROVIDER_XENDIT);
    }

    protected function baseUrl(): string
    {
        return 'https://api.xendit.co';
    }
}
