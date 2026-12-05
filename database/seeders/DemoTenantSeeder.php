<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh agar Web Admin dan aplikasi Flutter bisa langsung dicoba.
 */
class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        $netindo = Tenant::query()->firstOrCreate(
            ['slug' => 'netindo-net'],
            [
                'name' => 'Netindo RT/RW Net',
                'type' => Tenant::TYPE_RT_RW_NET,
                'owner_name' => 'Budi Santoso',
                'phone' => '081200000001',
                'email' => 'halo@netindo.test',
                'address' => 'Jl. Merdeka No. 10, Bandung',
                'subscription_plan' => 'pro',
                'customer_quota' => 250,
                'subscription_ends_at' => now()->addYear(),
                'is_active' => true,
                'settings' => ['billing_due_day' => 5, 'currency' => 'IDR'],
            ]
        );

        $mitraFiber = Tenant::query()->firstOrCreate(
            ['slug' => 'mitra-fiber'],
            [
                'name' => 'Mitra Fiber ISP',
                'type' => Tenant::TYPE_ISP,
                'owner_name' => 'Siti Aminah',
                'phone' => '081200000002',
                'email' => 'halo@mitrafiber.test',
                'address' => 'Jl. Sudirman No. 88, Jakarta',
                'subscription_plan' => 'basic',
                'customer_quota' => 100,
                'trial_ends_at' => now()->addDays(14),
                'is_active' => true,
                'settings' => ['billing_due_day' => 1, 'currency' => 'IDR'],
            ]
        );

        $this->makeUser('Super Admin InBill', 'superadmin@inbill.test', null, User::ROLE_SUPERADMIN);
        $this->makeUser('Admin Netindo', 'admin@netindo.test', $netindo, User::ROLE_ADMIN);
        $this->makeUser('Petugas Netindo', 'petugas@netindo.test', $netindo, User::ROLE_PETUGAS);
        $this->makeUser('Admin Mitra Fiber', 'admin@mitrafiber.test', $mitraFiber, User::ROLE_ADMIN);
    }

    protected function makeUser(string $name, string $email, ?Tenant $tenant, string $role): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'tenant_id' => $tenant?->getKey(),
                'name' => $name,
                'password' => 'password',
                'role' => $role,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // Pastikan role Spatie selalu sinkron (idempoten).
        $user->syncPrimaryRole();

        return $user;
    }
}
