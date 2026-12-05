<?php

namespace App\Services\MikroTik;

use App\Models\Customer;
use Illuminate\Support\Str;

/**
 * Mengubah struktur data mentah RouterOS menjadi {@see ImportRow}.
 *
 * Setiap sumber punya bentuk field berbeda:
 *  - /ppp/secret            : name, profile, remote-address, comment, disabled
 *  - /ip/hotspot/user       : name, profile, mac-address, comment, disabled
 *  - /ip/dhcp-server/lease  : address, mac-address, host-name, comment, dynamic
 */
class RouterOsDataMapper
{
    /**
     * Pola nomor WhatsApp Indonesia pada kolom comment.
     */
    protected const WHATSAPP_PATTERN = '/(?:\+?62|0)[\s\-]?8[1-9][0-9\s\-]{6,12}/';

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<ImportRow>
     */
    public function mapPpp(array $rows): array
    {
        return $this->map($rows, Customer::SERVICE_PPP, function (array $row): array {
            $username = $this->string($row, 'name');
            $comment = $this->string($row, 'comment');

            return [
                'internet_number' => $username,
                'name' => $this->resolveName($comment, $username),
                'whatsapp' => $this->extractWhatsapp($comment),
                'package_name' => $this->string($row, 'profile'),
                'status' => $this->resolveStatus($row),
                'ip_address' => $this->string($row, 'remote-address'),
                'mac_address' => null,
                'profile' => $this->string($row, 'profile'),
            ];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<ImportRow>
     */
    public function mapHotspot(array $rows): array
    {
        return $this->map($rows, Customer::SERVICE_HOTSPOT, function (array $row): array {
            $username = $this->string($row, 'name');
            $comment = $this->string($row, 'comment');

            return [
                'internet_number' => $username,
                'name' => $this->resolveName($comment, $username),
                'whatsapp' => $this->extractWhatsapp($comment),
                'package_name' => $this->string($row, 'profile'),
                'status' => $this->resolveStatus($row),
                'ip_address' => $this->string($row, 'address'),
                'mac_address' => $this->string($row, 'mac-address'),
                'profile' => $this->string($row, 'profile'),
            ];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<ImportRow>
     */
    public function mapDhcp(array $rows): array
    {
        return $this->map($rows, Customer::SERVICE_DHCP, function (array $row): array {
            $ip = $this->string($row, 'address');
            $hostName = $this->string($row, 'host-name');
            $comment = $this->string($row, 'comment');

            // DHCP tidak punya username, jadi nomor internet memakai host-name
            // dan bila kosong memakai alamat IP lease tersebut.
            $internetNumber = $hostName ?? $ip;

            return [
                'internet_number' => $internetNumber,
                'name' => $this->resolveName($comment, $hostName ?? $ip),
                'whatsapp' => $this->extractWhatsapp($comment),
                'package_name' => null,
                'status' => $this->resolveStatus($row),
                'ip_address' => $ip,
                'mac_address' => $this->string($row, 'mac-address'),
                'profile' => null,
            ];
        });
    }

    /**
     * Baris tanpa nomor internet tidak bisa dipakai sebagai pelanggan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): array<string, mixed>  $resolver
     * @return list<ImportRow>
     */
    protected function map(array $rows, string $serviceType, callable $resolver): array
    {
        $mapped = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $resolved = $resolver($row);
            $internetNumber = trim((string) ($resolved['internet_number'] ?? ''));

            if ($internetNumber === '') {
                continue;
            }

            $mapped[] = new ImportRow(
                serviceType: $serviceType,
                mikrotikId: $this->string($row, '.id'),
                internetNumber: $internetNumber,
                name: trim((string) ($resolved['name'] ?? $internetNumber)) ?: $internetNumber,
                whatsapp: $resolved['whatsapp'] ?? null,
                packageName: $resolved['package_name'] ?? null,
                status: (string) ($resolved['status'] ?? Customer::STATUS_ACTIVE),
                ipAddress: $resolved['ip_address'] ?? null,
                macAddress: $resolved['mac_address'] ?? null,
                profile: $resolved['profile'] ?? null,
                isDynamic: $this->isTruthy($row['dynamic'] ?? false),
            );
        }

        return $mapped;
    }

    /**
     * Ambil nama pelanggan dari comment; buang nomor telepon agar rapi.
     */
    protected function resolveName(?string $comment, ?string $fallback): string
    {
        $clean = $comment !== null
            ? trim((string) preg_replace(self::WHATSAPP_PATTERN, '', $comment))
            : '';

        $clean = trim((string) preg_replace('/^[\s\-|,:\/]+|[\s\-|,:\/]+$/u', '', $clean));
        $clean = trim((string) preg_replace('/\s{2,}/', ' ', $clean));

        if ($clean !== '') {
            return $clean;
        }

        return (string) ($fallback ?? '-');
    }

    protected function extractWhatsapp(?string $comment): ?string
    {
        if ($comment === null || $comment === '') {
            return null;
        }

        if (! preg_match(self::WHATSAPP_PATTERN, $comment, $matches)) {
            return null;
        }

        return Customer::normalizeWhatsapp($matches[0]);
    }

    /**
     * RouterOS hanya mengirim flag "disabled" saat nilainya true.
     *
     * @param  array<string, mixed>  $row
     */
    protected function resolveStatus(array $row): string
    {
        return $this->isTruthy($row['disabled'] ?? false)
            ? Customer::STATUS_INACTIVE
            : Customer::STATUS_ACTIVE;
    }

    protected function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return in_array(Str::lower(trim($value)), ['true', 'yes', '1'], true);
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function string(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        if ($value === null || is_array($value) || is_bool($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
