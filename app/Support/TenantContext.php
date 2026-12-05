<?php

namespace App\Support;

use App\Models\Tenant;
use Closure;

/**
 * Menyimpan tenant yang sedang aktif pada siklus hidup satu request/job.
 *
 * Kelas ini didaftarkan sebagai singleton (lihat AppServiceProvider) sehingga
 * global scope selalu membaca tenant yang sama di seluruh aplikasi.
 */
class TenantContext
{
    protected ?Tenant $tenant = null;

    /**
     * Tentukan tenant yang sedang aktif.
     */
    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    /**
     * Lepaskan konteks tenant (dipakai saat logout / sebelum request baru).
     */
    public function forget(): void
    {
        $this->tenant = null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    /**
     * Ambil nilai dari kolom settings milik tenant aktif.
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->tenant?->settings, $key, $default);
    }

    /**
     * Jalankan callback di dalam konteks tenant tertentu.
     *
     * Wajib dipakai pada queue job / console command / unit test yang
     * mengoperasikan data milik satu tenant, karena tidak ada user login
     * yang bisa dipakai untuk menebak tenant.
     */
    public function run(Tenant|int|null $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;

        $this->set(
            $tenant instanceof Tenant
                ? $tenant
                : ($tenant === null ? null : Tenant::query()->find($tenant))
        );

        try {
            return $callback($this->tenant);
        } finally {
            $this->tenant = $previous;
        }
    }

    /**
     * Jalankan callback tanpa pembatasan tenant (khusus Super Admin / job global).
     */
    public function withoutTenant(Closure $callback): mixed
    {
        return $this->run(null, $callback);
    }
}
