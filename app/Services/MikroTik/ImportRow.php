<?php

namespace App\Services\MikroTik;

use App\Models\Customer;

/**
 * Satu baris pelanggan yang sudah dinormalisasi dari data RouterOS.
 */
final class ImportRow
{
    public function __construct(
        public readonly string $serviceType,
        public readonly ?string $mikrotikId,
        public readonly string $internetNumber,
        public readonly string $name,
        public readonly ?string $whatsapp,
        public readonly ?string $packageName,
        public readonly string $status,
        public readonly ?string $ipAddress = null,
        public readonly ?string $macAddress = null,
        public readonly ?string $profile = null,
        public readonly bool $isDynamic = false,
    ) {}

    /**
     * Kunci stabil antara tahap pratinjau dan konfirmasi impor.
     */
    public function key(): string
    {
        return $this->serviceType.':'.($this->mikrotikId ?? $this->internetNumber);
    }

    public function serviceLabel(): string
    {
        return Customer::SERVICE_TYPES[$this->serviceType] ?? $this->serviceType;
    }

    public function statusLabel(): string
    {
        return Customer::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * Atribut siap pakai untuk Customer::create().
     *
     * `internet_number` sengaja tidak diisi: nomor internet dibangkitkan dari
     * kode mitra + 8 digit urutan. Username RouterOS tetap disimpan pada
     * `mikrotik_username` agar sinkronisasi perangkat tidak berubah.
     *
     * @return array<string, mixed>
     */
    public function toCustomerAttributes(int $routerId, int $tenantId): array
    {
        return [
            'tenant_id' => $tenantId,
            'router_id' => $routerId,
            'name' => $this->name,
            'whatsapp' => $this->whatsapp,
            'package_name' => $this->packageName,
            'status' => $this->status,
            'mikrotik_service_type' => $this->serviceType,
            'mikrotik_username' => $this->internetNumber,
            'mikrotik_profile' => $this->profile,
            'mikrotik_id' => $this->mikrotikId,
            'ip_address' => $this->ipAddress,
            'mac_address' => $this->macAddress,
            'imported_at' => now(),
        ];
    }

    /**
     * Bentuk array untuk ditampilkan pada halaman pratinjau / respons API.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key(),
            'service_type' => $this->serviceType,
            'service_label' => $this->serviceLabel(),
            'mikrotik_id' => $this->mikrotikId,
            'internet_number' => $this->internetNumber,
            'name' => $this->name,
            'whatsapp' => $this->whatsapp,
            'package_name' => $this->packageName,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'ip_address' => $this->ipAddress,
            'mac_address' => $this->macAddress,
            'profile' => $this->profile,
            'is_dynamic' => $this->isDynamic,
        ];
    }
}
