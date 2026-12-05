<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Tenant;
use App\Support\TenantContext;

/**
 * Aksi tulis (router, pelanggan, impor) hanya masuk akal di dalam konteks satu
 * mitra. Super Admin — yang tidak terikat tenant — tetap dapat melihat daftar,
 * tetapi tidak dapat menulis data tanpa konteks mitra.
 */
trait RequiresTenantContext
{
    protected function requireTenantContext(): Tenant
    {
        $tenant = app(TenantContext::class)->tenant();

        abort_if(
            $tenant === null,
            403,
            'Aksi ini harus dilakukan sebagai admin mitra. Super Admin tidak terikat pada satu mitra.'
        );

        return $tenant;
    }
}
