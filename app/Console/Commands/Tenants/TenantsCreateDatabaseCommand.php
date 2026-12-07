<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cria o banco de um inquilino no mesmo servidor PostgreSQL da conexão padrão (mesmo usuário).
 * Não toca no banco padrão. Rodar uma vez, na implantação do inquilino.
 */
class TenantsCreateDatabaseCommand extends Command
{
    protected $signature = 'tenants:create-database {tenant : Chave do inquilino (ex.: passeg)}';

    protected $description = 'Cria o banco PostgreSQL de um inquilino, se ainda não existir';

    public function handle(TenantManager $tenants): int
    {
        $tenant = $tenants->find((string) $this->argument('tenant'));
        if ($tenant === null || $tenant->isDefault) {
            $this->error('Informe um inquilino que não seja o padrão.');

            return self::INVALID;
        }

        $connection = DB::connection($tenants->baselineConnection());
        if ($connection->getDriverName() !== 'pgsql') {
            $this->error('Só há criação automática de banco para PostgreSQL.');

            return self::FAILURE;
        }

        $name = $tenants->databaseName($tenant);
        if (! preg_match('/^[a-z0-9_]+$/', $name)) {
            $this->error("Nome de banco inválido: {$name}");

            return self::FAILURE;
        }

        $exists = $connection->selectOne('select 1 as ok from pg_database where datname = ?', [$name]);
        if ($exists !== null) {
            $this->info("O banco {$name} já existe.");

            return self::SUCCESS;
        }

        $connection->statement('create database "'.$name.'"');
        $this->info("Banco {$name} criado. Próximo passo: php artisan tenants:migrate --tenant={$tenant->key} --force");

        return self::SUCCESS;
    }
}
