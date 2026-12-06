<?php

namespace Tests\Support;

use App\Models\Customer;
use App\Models\Tenant;
use App\Support\InternetNumber;

/**
 * Helper penomoran internet pada pengujian.
 *
 * Nomor internet = kode mitra (3 digit) + 8 digit urutan, sehingga test tidak
 * boleh memakai label bebas seperti `budi01`. Identitas RouterOS (username
 * PPPoE/Hotspot) disimpan terpisah pada `mikrotik_username`.
 */
trait InteractsWithCustomerNumbers
{
    /**
     * Nomor internet sah untuk sebuah mitra.
     */
    protected function internetNumberFor(Tenant $tenant, int $sequence = 1): string
    {
        return InternetNumber::format($tenant->numberPrefix(), $sequence);
    }

    /**
     * Pelanggan dengan username MikroTik tertentu (identitas RouterOS).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function customerWithUsername(Tenant $tenant, string $username, array $attributes = []): Customer
    {
        return Customer::factory()->forTenant($tenant)->create($attributes + [
            'mikrotik_username' => $username,
        ]);
    }
}
