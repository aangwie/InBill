<?php

namespace App\Services\MikroTik;

use App\Models\Router;

/**
 * Pembuat client MikroTik untuk sebuah router.
 *
 * Dibuat sebagai kontrak tersendiri agar pengujian dapat menyuntikkan gateway
 * palsu tanpa membuka koneksi TCP ke perangkat sungguhan.
 */
interface MikroTikGateway
{
    public function for(Router $router): MikroTikClientInterface;
}
