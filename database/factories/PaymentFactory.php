<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $period = now();

        return [
            'tenant_id' => Tenant::factory(),
            'invoice_id' => Invoice::factory(),
            'customer_id' => Customer::factory(),
            'payment_number' => sprintf(
                'PAY/%s/MTR-999/%s',
                $period->format('Ym'),
                fake()->unique()->numerify('####')
            ),
            'method' => Payment::METHOD_CASH,
            'channel' => null,
            'provider' => null,
            'amount' => 150000,
            'status' => Payment::STATUS_PAID,
            'collected_at' => now(),
            'paid_at' => now(),
        ];
    }

    /**
     * Tempelkan pembayaran ke invoice (tenant & pelanggan ikut disamakan).
     */
    public function forInvoice(Invoice $invoice): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->getKey(),
            'customer_id' => $invoice->customer_id,
        ]);
    }

    public function cash(): static
    {
        return $this->state(fn (): array => [
            'method' => Payment::METHOD_CASH,
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
        ]);
    }

    public function transfer(): static
    {
        return $this->state(fn (): array => [
            'method' => Payment::METHOD_TRANSFER,
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
            'proof_path' => 'payment-proofs/bukti-transfer.jpg',
        ]);
    }

    public function collectedBy(User $collector): static
    {
        return $this->state(fn (): array => [
            'collected_by' => $collector->getKey(),
            'collected_at' => now(),
        ]);
    }

    public function gateway(string $channel = 'qris', string $provider = Payment::PROVIDER_MIDTRANS): static
    {
        return $this->state(fn (): array => [
            'method' => Payment::METHOD_GATEWAY,
            'channel' => $channel,
            'provider' => $provider,
            'status' => Payment::STATUS_PENDING,
            'paid_at' => null,
            'collected_at' => null,
            'external_id' => 'INV-'.fake()->unique()->numerify('########'),
            'va_number' => $channel === 'qris' ? null : fake()->numerify('##########'),
            'qr_string' => $channel === 'qris' ? '00020101021226670016COM.GOJEK.WWW' : null,
            'expires_at' => now()->addDay(),
        ]);
    }
}
