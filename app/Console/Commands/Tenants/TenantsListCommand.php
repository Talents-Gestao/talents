<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

class TenantsListCommand extends Command
{
    protected $signature = 'tenants:list';

    protected $description = 'Lista os inquilinos, o prefixo, o banco e se o banco está pronto';

    public function handle(TenantManager $tenants): int
    {
        $rows = [];
        foreach ($tenants->all() as $tenant) {
            $rows[] = [
                $tenant->key,
                $tenant->isDefault ? '(raiz)' : $tenant->basePath(),
                $tenants->databaseName($tenant),
                $tenant->name(),
                $tenants->isAvailable($tenant) ? 'sim' : 'não',
            ];
        }

        $this->table(['Chave', 'Caminho', 'Banco', 'Marca', 'Banco pronto'], $rows);

        return self::SUCCESS;
    }
}
