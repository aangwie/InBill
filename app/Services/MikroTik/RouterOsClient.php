<?php

namespace App\Services\MikroTik;

use App\Exceptions\MikroTikException;
use App\Models\Customer;
use App\Models\Router;
use RouterOS\Client;
use RouterOS\Query;
use Throwable;

/**
 * Adapter tipis di atas library evilfreelancer/routeros-api-php.
 *
 * Satu instance = satu koneksi TCP ke router. Koneksi dibuat lazily saat
 * pemanggilan pertama dan dipakai ulang untuk seluruh endpoint pada instance
 * yang sama (mis. impor PPP + Hotspot + DHCP cukup satu koneksi).
 */
class RouterOsClient implements MikroTikClientInterface
{
    protected ?Client $client = null;

    public function __construct(protected Router $router) {}

    public function connectionInfo(): array
    {
        $identity = $this->read('/system/identity/print')[0] ?? [];
        $resource = $this->read('/system/resource/print')[0] ?? [];

        return [
            'identity' => $identity['name'] ?? null,
            'version' => $resource['version'] ?? null,
            'board_name' => $resource['board-name'] ?? null,
            'architecture' => $resource['architecture-name'] ?? null,
            'uptime' => $resource['uptime'] ?? null,
        ];
    }

    public function pppSecrets(): array
    {
        return $this->read(Customer::SERVICE_ENDPOINTS[Customer::SERVICE_PPP]);
    }

    public function hotspotUsers(): array
    {
        return $this->read(Customer::SERVICE_ENDPOINTS[Customer::SERVICE_HOTSPOT]);
    }

    public function dhcpLeases(): array
    {
        return $this->read(Customer::SERVICE_ENDPOINTS[Customer::SERVICE_DHCP]);
    }

    /**
     * Kirim perintah "print" ke RouterOS dan kembalikan daftar baris.
     *
     * @return list<array<string, mixed>>
     *
     * @throws MikroTikException
     */
    protected function read(string $endpoint): array
    {
        try {
            $response = $this->client()->query(new Query($endpoint))->read();
        } catch (Throwable $e) {
            throw MikroTikException::unreachable($this->router, $e->getMessage());
        }

        if (! is_array($response)) {
            return [];
        }

        return array_values(array_filter($response, 'is_array'));
    }

    /**
     * @throws MikroTikException
     */
    protected function client(): Client
    {
        if ($this->client instanceof Client) {
            return $this->client;
        }

        if (! $this->router->is_active) {
            throw MikroTikException::inactive($this->router);
        }

        if (blank($this->router->password)) {
            throw MikroTikException::missingCredentials($this->router);
        }

        try {
            $this->client = new Client([
                'host' => $this->router->host,
                'user' => $this->router->username,
                'pass' => $this->router->password,
                'port' => $this->router->effectivePort(),
                'ssl' => $this->router->use_ssl,
                'timeout' => (int) config('services.mikrotik.timeout', 5),
                'socket_timeout' => (int) config('services.mikrotik.socket_timeout', 10),
                'attempts' => 1,
                'delay' => 0,
            ]);
        } catch (Throwable $e) {
            throw MikroTikException::unreachable($this->router, $e->getMessage());
        }

        return $this->client;
    }
}
