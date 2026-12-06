<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\WhatsAppSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppSession>
 */
class WhatsAppSessionFactory extends Factory
{
    protected $model = WhatsAppSession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'session_key' => 'mitra-'.fake()->unique()->numberBetween(1000, 9999),
            'status' => WhatsAppSession::STATUS_DISCONNECTED,
            'notify_on_paid' => true,
            'notify_on_unpaid' => false,
            'paid_template' => WhatsAppSession::DEFAULT_PAID_TEMPLATE,
            'unpaid_template' => WhatsAppSession::DEFAULT_UNPAID_TEMPLATE,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->getKey(),
            'session_key' => 'mitra-'.$tenant->getKey(),
        ]);
    }

    public function connected(?string $phone = '628123456789'): static
    {
        return $this->state(fn (): array => [
            'status' => WhatsAppSession::STATUS_CONNECTED,
            'phone_number' => $phone,
            'connected_at' => now(),
            'last_checked_at' => now(),
        ]);
    }

    public function waitingQr(string $qr = 'qr-payload-demo'): static
    {
        return $this->state(fn (): array => [
            'status' => WhatsAppSession::STATUS_WAITING_QR,
            'qr_string' => $qr,
            'qr_expires_at' => now()->addMinutes(2),
            'last_checked_at' => now(),
        ]);
    }
}
