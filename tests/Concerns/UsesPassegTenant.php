<?php

namespace Tests\Concerns;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Support\Facades\Artisan;

/**
 * Testes com o inquilino PASSEG: o banco dele é outro SQLite em memória (outra conexão PDO),
 * migrado do zero em cada teste. Use {@see inPasseg()} para criar e conferir dados do lado dele.
 */
trait UsesPassegTenant
{
    protected function setUpUsesPassegTenant(): void
    {
        // Trava de segurança: estes testes trocam o banco padrão; só rodam sobre o SQLite em memória.
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->fail('Os testes de inquilino exigem o SQLite em memória como banco padrão.');
        }

        config([
            'database.connections.tenant_passeg' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        // Migrator direto, com a conexão explícita: o comando artisan é reaproveitado entre testes.
        $migrator = app('migrator');
        $migrator->usingConnection('tenant_passeg', function () use ($migrator) {
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }
            $migrator->run([database_path('migrations')]);
        });
    }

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
