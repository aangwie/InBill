<?php

namespace Tests\Support;

use App\Exceptions\MikroTikException;
use App\Models\Router;
use App\Services\MikroTik\MikroTikClientInterface;

/**
 * Client MikroTik palsu: mengembalikan data yang sudah disiapkan pengujian
 * tanpa membuka koneksi TCP ke perangkat asli.
 */
class FakeMikroTikClient implements MikroTikClientInterface
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $ppp = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $hotspot = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $dhcp = [];

    /**
     * @var array<string, mixed>
     */
    public array $info = [
        'identity' => 'MikroTik-Lab',
        'version' => '7.15.3',
        'board_name' => 'RB4011iGS+',
        'architecture' => 'arm',
        'uptime' => '1w2d',
    ];

    /**
     * Bila diisi, setiap pemanggilan akan melempar MikroTikException.
     */
    public ?string $failWith = null;

    public function __construct(protected ?Router $router = null) {}

    public function setRouter(Router $router): void
    {
        $this->router = $router;
    }

    public function connectionInfo(): array
    {
        $this->guard();

        return $this->info;
    }

    public function pppSecrets(): array
    {
        $this->guard();

        return $this->ppp;
    }

    public function hotspotUsers(): array
    {
        $this->guard();

        return $this->hotspot;
    }

    public function dhcpLeases(): array
    {
        $this->guard();

        return $this->dhcp;
    }

    protected function guard(): void
    {
        if ($this->failWith === null) {
            return;
        }

        $router = $this->router ?? (new Router)->forceFill([
            'name' => 'Router Uji',
            'host' => '192.0.2.1',
            'username' => 'tester',
        ]);

        throw MikroTikException::unreachable($router, $this->failWith);
    }
}
