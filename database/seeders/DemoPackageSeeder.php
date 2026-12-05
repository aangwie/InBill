<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Package;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Data contoh paket internet + penerapannya ke pelanggan demo.
 *
 * Nama profil MikroTik sengaja disamakan dengan `package_name` pada
 * DemoCustomerSeeder agar mekanisme pencocokan otomatis saat impor ikut
 * terlihat pada data contoh.
 */
class DemoPackageSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'netindo-net')->first();

        if ($tenant === null) {
            return;
        }

        $samples = [
            ['Paket 10 Mbps', 'P10', '10 Mbps', '10 Mbps', 150000],
            ['Paket 20 Mbps', 'P20', '20 Mbps', '20 Mbps', 200000],
            ['Paket 30 Mbps', 'P30', '30 Mbps', '30 Mbps', 275000],
            ['Hotspot Harian', 'HS1D', 'Hotspot 1 Hari', 'Hotspot 1 Hari', 5000],
            ['Hotspot Mingguan', 'HS7D', 'Hotspot 7 Hari', 'Hotspot 7 Hari', 25000],
            ['DHCP Static', 'DHCPS', 'DHCP Static', 'DHCP Static', 0],
        ];

        foreach ($samples as [$name, $code, $profile, $speed, $fee]) {
            Package::query()->firstOrCreate(
                ['tenant_id' => $tenant->getKey(), 'name' => $name],
                [
                    'code' => $code,
                    'mikrotik_profile' => $profile,
                    'speed' => $speed,
                    'monthly_fee' => $fee,
                    'description' => 'Paket contoh untuk data demo.',
                    'is_active' => true,
                ]
            );
        }

        /*
         * Terapkan paket ke pelanggan demo dengan mencocokkan nama profil
         * MikroTik (kolom `package_name` pada data demo berisi profil).
         */
        $packages = Package::query()
            ->forTenant($tenant->getKey())
            ->get()
            ->keyBy(fn (Package $package): string => (string) $package->mikrotik_profile);

        Customer::query()
            ->forTenant($tenant->getKey())
            ->whereNull('package_id')
            ->get()
            ->each(function (Customer $customer) use ($packages): void {
                $package = $packages->get((string) $customer->package_name);

                if ($package !== null) {
                    $customer->applyPackage($package);
                }
            });
    }
}
