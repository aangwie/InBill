<?php

namespace Tests\Support;

use App\Models\Router;
use App\Services\MikroTik\MikroTikClientInterface;
use App\Services\MikroTik\MikroTikGateway;

class FakeMikroTikGateway implements MikroTikGateway
{
    public function __construct(public FakeMikroTikClient $client) {}

    public function for(Router $router): MikroTikClientInterface
    {
        $this->client->setRouter($router);

        return $this->client;
    }
}
