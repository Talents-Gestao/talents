<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

class TenantsListCommand extends Command
{
    protected $signature = 'tenants:list';

    protected $description = 'Lista os inquilinos, o prefixo e a marca (banco único, separados por tenant_key)';

    public function handle(TenantManager $tenants): int
    {
        $rows = [];
        foreach ($tenants->all() as $tenant) {
            $rows[] = [
                $tenant->key,
                $tenant->isDefault ? '(raiz)' : $tenant->basePath(),
                $tenant->name(),
            ];
        }

        $this->table(['Chave (tenant_key)', 'Caminho', 'Marca'], $rows);

        return self::SUCCESS;
    }
}
