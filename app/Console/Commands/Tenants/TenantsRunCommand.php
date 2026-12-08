<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Roda um comando artisan em cada inquilino (ou nos indicados), no contexto dele: banco, disco,
 * cache, SMTP e URLs. É assim que o scheduler roda os comandos agendados.
 */
class TenantsRunCommand extends Command
{
    protected $signature = 'tenants:run
        {line : Comando artisan com argumentos, entre aspas (ex.: "nr1:recalculate 12")}
        {--tenant=* : Só estes inquilinos (padrão: todos com banco pronto)}';

    protected $description = 'Roda um comando artisan em cada inquilino';

    public function handle(TenantManager $tenants): int
    {
        $line = trim((string) $this->argument('line'));
        if ($line === '' || str_starts_with($line, 'tenants:')) {
            $this->error('Informe um comando que não seja tenants:*.');

            return self::INVALID;
        }

        $selected = $this->selectedTenants($tenants);
        if ($selected === null) {
            return self::INVALID;
        }

        $status = self::SUCCESS;
        foreach ($selected as $tenant) {
            if (! $tenants->isAvailable($tenant)) {
                $this->warn("[{$tenant->key}] banco não está pronto; pulado.");

                continue;
            }

            $this->line("<info>[{$tenant->key}]</info> {$line}");
            $code = $tenants->run($tenant, fn () => Artisan::call($line, [], $this->output));
            if ($code !== self::SUCCESS) {
                $status = $code;
            }
        }

        return $status;
    }

    /** @return list<Tenant>|null */
    private function selectedTenants(TenantManager $tenants): ?array
    {
        $keys = array_filter((array) $this->option('tenant'));
        if ($keys === []) {
            return array_values($tenants->all());
        }

        $selected = [];
        foreach ($keys as $key) {
            $tenant = $tenants->find((string) $key);
            if ($tenant === null) {
                $this->error("Inquilino desconhecido: {$key}");

                return null;
            }
            $selected[] = $tenant;
        }

        return $selected;
    }
}
