<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Router;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data contoh pelanggan & router agar dashboard langsung terisi setelah
 * `php artisan migrate --seed`.
 *
 * Router demo sengaja dibuat NONAKTIF karena kredensialnya belum nyata —
 * aktifkan setelah host/username/password API diisi lewat menu Router MikroTik.
 */
class DemoCustomerSeeder extends Seeder
{
    public function run(): void
    {
        $netindo = Tenant::query()->where('slug', 'netindo-net')->first();

        if ($netindo === null) {
            return;
        }

        $router = Router::query()->firstOrCreate(
            ['tenant_id' => $netindo->getKey(), 'name' => 'Router Demo Netindo'],
            [
                'host' => '192.168.88.1',
                'api_port' => Router::DEFAULT_API_PORT,
                'username' => 'inbill',
                'password' => 'ganti-password-ini',
                'use_ssl' => false,
                'is_active' => false,
            ]
        );

        $samples = [
            ['budi01', 'Budi Santoso', '081234567890', '10 Mbps', 150000, Customer::SERVICE_PPP, Customer::STATUS_ACTIVE, '10.10.0.2'],
            ['siti02', 'Siti Aminah', '081298765432', '20 Mbps', 200000, Customer::SERVICE_PPP, Customer::STATUS_ACTIVE, '10.10.0.3'],
            ['tono03', 'Tono Wijaya', '081377788899', '10 Mbps', 150000, Customer::SERVICE_PPP, Customer::STATUS_ISOLATED, '10.10.0.4'],
            ['rina04', 'Rina Kartika', '081255566677', '30 Mbps', 275000, Customer::SERVICE_PPP, Customer::STATUS_ACTIVE, '10.10.0.5'],
            ['agus05', 'Agus Setiawan', '081911122233', '10 Mbps', 150000, Customer::SERVICE_PPP, Customer::STATUS_INACTIVE, '10.10.0.6'],
            ['warga-rw05-01', 'Warga RW 05 No. 1', '081344455566', 'Hotspot 1 Hari', 5000, Customer::SERVICE_HOTSPOT, Customer::STATUS_ACTIVE, '172.16.0.11'],
            ['warga-rw05-02', 'Warga RW 05 No. 2', '081344455577', 'Hotspot 1 Hari', 5000, Customer::SERVICE_HOTSPOT, Customer::STATUS_ACTIVE, '172.16.0.12'],
            ['pos-kamling', 'Pos Kamling RW 05', '081344455588', 'Hotspot 7 Hari', 25000, Customer::SERVICE_HOTSPOT, Customer::STATUS_ACTIVE, '172.16.0.13'],
            ['pc-kantor', 'PC Kantor Netindo', '081200000001', 'DHCP Static', 0, Customer::SERVICE_DHCP, Customer::STATUS_ACTIVE, '192.168.88.10'],
            ['cctv-gerbang', 'CCTV Gerbang', null, 'DHCP Static', 0, Customer::SERVICE_DHCP, Customer::STATUS_ACTIVE, '192.168.88.11'],
            ['laptop-teknisi', 'Laptop Teknisi', '081200000002', 'DHCP Static', 0, Customer::SERVICE_DHCP, Customer::STATUS_ACTIVE, '192.168.88.12'],
        ];

        foreach ($samples as [$username, $name, $wa, $package, $fee, $service, $status, $ip]) {
            // Identitas RouterOS = username; nomor internet dibangkitkan model
            // dengan format kode mitra (3 digit) + 8 digit urutan.
            Customer::query()->firstOrCreate(
                ['tenant_id' => $netindo->getKey(), 'mikrotik_username' => $username],
                [
                    'router_id' => $router->getKey(),
                    'name' => $name,
                    'whatsapp' => $wa,
                    'package_name' => $package,
                    'monthly_fee' => $fee,
                    'status' => $status,
                    'mikrotik_service_type' => $service,
                    'mikrotik_profile' => $package,
                    'mikrotik_id' => '*'.Str::random(4),
                    'ip_address' => $ip,
                    'imported_at' => now(),
                ]
            );
        }
    }
}
