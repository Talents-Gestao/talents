<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Support\Companies\CompanyModuleAccess;
use Illuminate\Console\Command;

/**
 * Só leitura: compara os módulos de cada empresa do inquilino corrente com os que ela tinha na conversão
 * (`module_access_backup`). Logo após o deploy não deve haver diferença; depois, o que aparece são edições do admin.
 * Para todos os inquilinos: `php artisan tenants:run companies:check-module-access`.
 */
class CheckCompanyModuleAccessCommand extends Command
{
    protected $signature = 'companies:check-module-access';

    protected $description = 'Compara os módulos das empresas com o estado da conversão (só leitura)';

    public function handle(): int
    {
        $differences = [];
        $checked = 0;

        foreach (Company::query()->whereNotNull('module_access_backup')->orderBy('id')->get() as $company) {
            $checked++;
            $converted = $company->module_access_backup['converted'] ?? [];
            foreach (CompanyModuleAccess::MODULES as $key => $module) {
                $before = $converted[$module['column']] ?? null;
                $now = CompanyModuleAccess::enabled($company, $key);
                if ($before !== null && $before !== $now) {
                    $differences[] = [$company->id, $company->name, $module['label'], $before ? 'sim' : 'não', $now ? 'sim' : 'não'];
                }
            }
        }

        $this->line("Empresas conferidas: {$checked}");

        if ($differences === []) {
            $this->info('Nenhuma diferença desde a conversão.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Empresa', 'Módulo', 'Na conversão', 'Agora'], $differences);

        return self::FAILURE;
    }
}
