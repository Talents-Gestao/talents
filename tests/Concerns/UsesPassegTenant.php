<?php

namespace Tests\Concerns;

use App\Tenancy\TenantManager;
use Closure;

/**
 * Testes com o inquilino PASSEG no banco único (PRD 2.7): os dados dos dois lados ficam no mesmo banco, separados
 * por `tenant_key`. Use {@see inPasseg()} para criar e conferir dados do lado dele.
 */
trait UsesPassegTenant
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inPasseg(Closure $callback): mixed
    {
        return app(TenantManager::class)->run('passeg', fn () => $callback());
    }
}
