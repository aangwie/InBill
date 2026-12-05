<?php

namespace App\Services\MikroTik;

use App\Models\Customer;

/**
 * Pilihan sumber data saat impor pelanggan (3 checkbox pada form impor).
 */
final class ImportOptions
{
    public function __construct(
        public readonly bool $ppp = true,
        public readonly bool $hotspot = false,
        public readonly bool $dhcp = false,
        public readonly bool $dhcpStaticOnly = true,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $sources = array_map('strval', (array) ($data['sources'] ?? []));

        return new self(
            ppp: in_array(Customer::SERVICE_PPP, $sources, true),
            hotspot: in_array(Customer::SERVICE_HOTSPOT, $sources, true),
            dhcp: in_array(Customer::SERVICE_DHCP, $sources, true),
            dhcpStaticOnly: filter_var(
                $data['dhcp_static_only'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            ),
        );
    }

    /**
     * @return list<string>
     */
    public function sources(): array
    {
        return array_values(array_filter([
            $this->ppp ? Customer::SERVICE_PPP : null,
            $this->hotspot ? Customer::SERVICE_HOTSPOT : null,
            $this->dhcp ? Customer::SERVICE_DHCP : null,
        ]));
    }

    public function hasAnySource(): bool
    {
        return $this->sources() !== [];
    }

    /**
     * @return array<string, bool>
     */
    public function toArray(): array
    {
        return [
            'ppp' => $this->ppp,
            'hotspot' => $this->hotspot,
            'dhcp' => $this->dhcp,
            'dhcp_static_only' => $this->dhcpStaticOnly,
        ];
    }

    /**
     * Label ringkas untuk ditampilkan pada halaman pratinjau.
     */
    public function label(): string
    {
        $labels = array_map(
            fn (string $service): string => Customer::SERVICE_TYPES[$service],
            $this->sources()
        );

        $label = implode(' + ', $labels);

        if ($this->dhcp && $this->dhcpStaticOnly) {
            $label .= ' (lease static saja)';
        }

        return $label;
    }
}
