<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Izin granular yang akan dipakai modul pelanggan, tagihan, MikroTik, dst.
     *
     * @var array<string, string>
     */
    public const PERMISSIONS = [
        'tenants.view' => 'Melihat daftar mitra',
        'tenants.manage' => 'Mengelola mitra',
        'users.view' => 'Melihat pengguna',
        'users.manage' => 'Mengelola pengguna',
        'customers.view' => 'Melihat pelanggan',
        'customers.manage' => 'Mengelola pelanggan',
        'customers.import' => 'Mengimpor pelanggan dari MikroTik',
        'packages.view' => 'Melihat paket internet',
        'packages.manage' => 'Mengelola paket internet & harganya',
        'routers.view' => 'Melihat daftar router MikroTik',
        'routers.manage' => 'Mengelola router MikroTik',
        'invoices.view' => 'Melihat tagihan',
        'invoices.manage' => 'Membuat / mengubah tagihan',
        'payments.view' => 'Melihat riwayat pembayaran',
        'payments.manage' => 'Mencatat pembayaran manual',
        'payments.gateway' => 'Memproses pembayaran payment gateway',
        'settings.gateway' => 'Mengatur kredensial payment gateway platform',
        'settings.whatsapp' => 'Mengatur base URL gateway WhatsApp platform',
        'settings.maintenance' => 'Menjalankan pemeliharaan platform (pull GitHub, migrasi, cache, symlink)',
        'whatsapp.view' => 'Melihat sesi WhatsApp mitra',
        'whatsapp.manage' => 'Menghubungkan & mengatur WhatsApp mitra',
        'settlements.view' => 'Melihat klaim dana gateway ke Super Admin',
        'settlements.request' => 'Mengajukan klaim dana gateway',
        'settlements.manage' => 'Meninjau dan membayar klaim mitra',
        'mikrotik.sync' => 'Sinkronisasi perangkat MikroTik',
    ];

    /**
     * Izin bawaan untuk masing-masing peran.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        User::ROLE_ADMIN => [
            'users.view',
            'users.manage',
            'customers.view',
            'customers.manage',
            'customers.import',
            'packages.view',
            'packages.manage',
            'routers.view',
            'routers.manage',
            'invoices.view',
            'invoices.manage',
            'payments.view',
            'payments.manage',
            'payments.gateway',
            'settlements.view',
            'settlements.request',
            'whatsapp.view',
            'whatsapp.manage',
            'mikrotik.sync',
        ],
        User::ROLE_PETUGAS => [
            'customers.view',
            'packages.view',
            'invoices.view',
            'payments.view',
            'payments.manage',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::PERMISSIONS) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (User::ROLES as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        // Super Admin memegang seluruh izin; Gate::before juga sudah membuatnya
        // selalu lolos pemeriksaan (lihat AppServiceProvider).
        Role::findByName(User::ROLE_SUPERADMIN, 'web')
            ->syncPermissions(Permission::query()->pluck('name')->all());

        foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
            Role::findByName($roleName, 'web')->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
