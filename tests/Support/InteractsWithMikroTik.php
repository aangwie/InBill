<?php

namespace Tests\Support;

use App\Services\MikroTik\MikroTikGateway;
use Tests\TestCase;

/**
 * Helper untuk menguji alur MikroTik tanpa perangkat asli.
 */
trait InteractsWithMikroTik
{
    protected FakeMikroTikClient $mikrotik;

    protected function fakeMikroTik(): FakeMikroTikClient
    {
        $this->mikrotik = new FakeMikroTikClient;

        /** @var TestCase&static $this */
        $this->app->instance(MikroTikGateway::class, new FakeMikroTikGateway($this->mikrotik));

        return $this->mikrotik;
    }
}
