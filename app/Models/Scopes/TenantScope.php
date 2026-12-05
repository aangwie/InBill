<?php

namespace App\Models\Scopes;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope yang membatasi setiap query hanya pada tenant aktif.
 *
 * Bila tidak ada tenant aktif (Super Admin, console, queue job tanpa konteks)
 * scope ini tidak menambahkan kondisi apa pun.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            return;
        }

        $column = method_exists($model, 'getTenantColumnName')
            ? $model->getTenantColumnName()
            : 'tenant_id';

        $builder->where($model->getTable().'.'.$column, $context->id());
    }
}
