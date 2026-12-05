<?php

namespace Tests\Support;

use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGateway;

/**
 * Helper untuk menguji alur payment gateway tanpa panggilan HTTP.
 */
trait InteractsWithPayments
{
    protected FakePaymentGateway $gateway;

    protected function fakeGateway(string $provider = 'midtrans'): FakePaymentGateway
    {
        $this->gateway = new FakePaymentGateway($provider);

        app(GatewayManager::class)->fake($this->gateway);

        return $this->gateway;
    }

    /**
     * Daftarkan fake untuk beberapa provider sekaligus.
     */
    protected function fakeGatewayFor(string ...$providers): FakePaymentGateway
    {
        $fake = new FakePaymentGateway($providers[0] ?? 'midtrans');

        $manager = app(GatewayManager::class);

        foreach ($providers as $provider) {
            $manager->fake(new FakePaymentGateway($provider));
        }

        $manager->fake($fake);

        return $fake;
    }

    /**
     * Ambil gateway asli (untuk menguji verifikasi signature).
     */
    protected function realGateway(string $provider): PaymentGateway
    {
        app(GatewayManager::class)->forget();

        return app(GatewayManager::class)->driver($provider);
    }
}
