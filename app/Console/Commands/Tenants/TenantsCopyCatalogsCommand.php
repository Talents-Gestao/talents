<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantCatalogCopier;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

/**
 * Copia todos os catálogos da Talents para um inquilino ({@see TenantCatalogCopier}). Os do NR-1 já chegam sozinhos
 * pela rotina agendada `tenants:provision-accesses`; este comando cobre os demais (feedback, entrevistas, tarefas,
 * comercial etc.). Rodar de novo não duplica.
 */
class TenantsCopyCatalogsCommand extends Command
{
    protected $signature = 'tenants:copy-catalogs
        {tenant : Inquilino de destino (ex.: passeg)}
        {--dry-run : Só mostra o que seria copiado}';

    protected $description = 'Copia os catálogos da Talents para um inquilino';

    public function handle(TenantManager $tenants, TenantCatalogCopier $copier): int
    {
        $target = $tenants->find((string) $this->argument('tenant'));
        if ($target === null || $target->isDefault) {
            $this->error('Informe um inquilino de destino que não seja o padrão (a Talents nunca recebe a cópia).');

            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');
        $summary = $copier->copy($target, null, $dryRun);

        $this->table(['Tabela', 'Linhas', 'Situação'], $summary);
        $this->info($dryRun ? 'Simulação concluída; nada foi gravado.' : "Catálogos copiados para {$target->name()}.");

        return self::SUCCESS;
    }
}
