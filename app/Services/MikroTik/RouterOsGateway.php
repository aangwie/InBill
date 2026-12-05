<?php

namespace App\Services\MikroTik;

use App\Models\Router;

class RouterOsGateway implements MikroTikGateway
{
    public function for(Router $router): MikroTikClientInterface
    {
        return new RouterOsClient($router);
    }
}
