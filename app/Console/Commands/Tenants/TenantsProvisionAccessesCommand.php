<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantAccessProvisioner;
use App\Tenancy\TenantCatalogCopier;
use Illuminate\Console\Command;

/**
 * Rotina (a cada 10 min, bootstrap/app.php): leva os Acessos ativos das empresas vinculadas a um inquilino (PASSEG)
 * ao login de lá: cria o que falta, inclusive Acessos anteriores à funcionalidade e os que falharam, e envia o
 * convite que nunca saiu. Antes, copia uma vez os catálogos do NR-1 para o inquilino novo (TenantCatalogCopier). Idempotente; nunca reenvia para quem já tem convite pendente ou senha definida. Roda no
 * inquilino padrão (nos outros, nenhuma empresa é vinculada).
 */
class TenantsProvisionAccessesCommand extends Command
{
    protected $signature = 'tenants:provision-accesses';

    protected $description = 'Provisiona no inquilino vinculado (PASSEG) os Acessos da empresa cliente que ainda não têm login';

    public function handle(TenantAccessProvisioner $provisioner, TenantCatalogCopier $catalogs): int
    {
        // Inquilino novo: catálogos do NR-1 (planos, modelos e instrumentos, vídeos, regras de soluções) uma vez.
        foreach ($catalogs->ensureAutomatic() as $tenant => $result) {
            $this->info("Catálogos para {$tenant}: {$result}");
        }

        $counts = $provisioner->reconcileAll();

        $this->info($counts === []
            ? 'Nenhum Acesso de empresa vinculada.'
            : collect($counts)->map(fn (int $n, string $result) => "{$result}: {$n}")->implode(' · '));

        return self::SUCCESS;
    }
}
