<?php

namespace Tests\Support;

use App\Services\WhatsApp\SessionState;
use App\Services\WhatsApp\WhatsAppGatewayManager;

/**
 * Helper untuk menguji alur WhatsApp tanpa panggilan HTTP keluar.
 */
trait InteractsWithWhatsApp
{
    protected FakeWhatsAppGateway $whatsapp;

    protected function fakeWhatsApp(SessionState|FakeWhatsAppGateway|null $gateway = null): FakeWhatsAppGateway
    {
        $this->whatsapp = $gateway instanceof FakeWhatsAppGateway
            ? $gateway
            : new FakeWhatsAppGateway($gateway);

        app(WhatsAppGatewayManager::class)->fake($this->whatsapp);

        return $this->whatsapp;
    }
}
