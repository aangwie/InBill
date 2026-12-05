<?php

namespace App\Models\Concerns;

use App\Exceptions\TenantIsolationException;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pasang trait ini pada semua model yang datanya dimiliki oleh satu tenant
 * (users, pelanggan, tagihan, pembayaran, perangkat MikroTik, dst).
 *
 * Yang didapat otomatis:
 *  - global scope tenant (baca data hanya milik tenant aktif)
 *  - pengisian tenant_id saat create
 *  - proteksi agar tenant_id tidak bisa dipindah ke tenant lain
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($model->getAttribute($model->getTenantColumnName()) === null && $context->hasTenant()) {
                $model->setAttribute($model->getTenantColumnName(), $context->id());
            }
        });

        static::updating(function (Model $model): void {
            $context = app(TenantContext::class);

            if (! $context->hasTenant() || ! $model->isDirty($model->getTenantColumnName())) {
                return;
            }

            throw TenantIsolationException::cannotMoveTenant($model::class);
        });
    }

    /**
     * Nama kolom foreign key tenant pada tabel model ini.
     */
    public function getTenantColumnName(): string
    {
        return 'tenant_id';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    /**
     * Batasi query ke tenant tertentu (mengabaikan tenant aktif).
     */
    public function scopeForTenant(Builder $query, Tenant|int $tenant): Builder
    {
        return $query
            ->withoutGlobalScope(TenantScope::class)
            ->where(
                $this->getTable().'.'.$this->getTenantColumnName(),
                $tenant instanceof Tenant ? $tenant->getKey() : $tenant
            );
    }

    /**
     * Lihat data lintas tenant (khusus Super Admin / laporan global).
     */
    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }

    public function belongsToTenant(Tenant|int|null $tenant): bool
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        if ($tenantId === null) {
            return false;
        }

        return (int) $this->getAttribute($this->getTenantColumnName()) === (int) $tenantId;
    }
}
