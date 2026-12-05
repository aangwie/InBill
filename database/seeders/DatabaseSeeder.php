<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            DemoTenantSeeder::class,
            DemoCustomerSeeder::class,
            // Paket dibuat & diterapkan setelah pelanggan demo ada.
            DemoPackageSeeder::class,
            DemoInvoiceSeeder::class,
            DemoPaymentSeeder::class,
            DemoGatewaySeeder::class,
        ]);
    }
}
