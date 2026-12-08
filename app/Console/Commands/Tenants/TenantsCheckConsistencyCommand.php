<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantConsistency;
use Illuminate\Console\Command;

/**
 * Confere no banco único que nenhum registro aponta para um pai de outro inquilino (só lê). Rodar depois do deploy
 * e do tenants:copy-catalogs; sai com erro se achar inconsistência.
 */
class TenantsCheckConsistencyCommand extends Command
{
    protected $signature = 'tenants:check-consistency';

    protected $description = 'Confere que o tenant_key de cada registro é igual ao do pai (só leitura)';

    public function handle(): int
    {
        $relations = count(TenantConsistency::relations());
        $mismatches = TenantConsistency::mismatches();

        if ($mismatches === []) {
            $this->info("Consistente: {$relations} vínculos filho → pai conferidos, nenhum com inquilino diferente.");

            return self::SUCCESS;
        }

        $this->table(['Tabela', 'Coluna', 'Pai', 'Registros'], array_map(fn (array $m) => array_values($m), $mismatches));
        $this->error('Há registros apontando para um pai de outro inquilino.');

        return self::FAILURE;
    }
}
