<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Filtro global: só os registros do inquilino corrente (coluna `tenant_key`). */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (TenantManager::appliesTo($model->getTable())) {
            $builder->where($model->qualifyColumn('tenant_key'), TenantManager::currentKey());
        }
    }
}
