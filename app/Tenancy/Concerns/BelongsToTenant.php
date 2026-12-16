<?php

namespace App\Tenancy\Concerns;

use App\Tenancy\TenantManager;
use App\Tenancy\TenantMismatchException;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de um inquilino (banco único, PRD 2.7): toda consulta Eloquent filtra pelo inquilino corrente e todo
 * registro novo nasce com o `tenant_key` dele. Gravar com outro inquilino ou trocar o inquilino de um registro é
 * recusado (exceção), nunca corrigido em silêncio.
 *
 * Sair do filtro só com {@see withoutTenantScope()}, com motivo no código e teste (comandos de sistema).
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if (! TenantManager::appliesTo($model->getTable())) {
                return;
            }
            $current = TenantManager::currentKey();
            $given = $model->getAttribute('tenant_key');

            if ($given === null || $given === '') {
                $model->setAttribute('tenant_key', $current);

                return;
            }

            if ($given !== $current) {
                throw TenantMismatchException::forModel($model, (string) $given, $current);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_key')) {
                throw TenantMismatchException::forModel($model, (string) $model->getAttribute('tenant_key'), (string) $model->getOriginal('tenant_key'));
            }
        });
    }

    /** Consulta sem o filtro de inquilino: só para comandos de sistema, com motivo registrado no código. */
    public static function withoutTenantScope(): Builder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }
}
