<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Roda as migrations no banco de cada inquilino além do padrão (o padrão continua no
 * `php artisan migrate` de sempre). Banco ainda inexistente é avisado e pulado, sem erro,
 * para não derrubar o deploy antes de o banco ser criado.
 */
class TenantsMigrateCommand extends Command
{
    protected $signature = 'tenants:migrate
        {--tenant=* : Só estes inquilinos}
        {--force : Obrigatório em produção}';

    protected $description = 'Roda as migrations nos bancos dos inquilinos (exceto o padrão)';

    public function handle(TenantManager $tenants): int
    {
        $keys = array_filter((array) $this->option('tenant'));
        $status = self::SUCCESS;

        foreach ($tenants->others() as $tenant) {
            if ($keys !== [] && ! in_array($tenant->key, $keys, true)) {
                continue;
            }

            $reachable = $tenants->run($tenant, function () {
                try {
                    DB::connection()->getPdo();

                    return true;
                } catch (\Throwable) {
                    return false;
                }
            });

            if (! $reachable) {
                $this->warn("[{$tenant->key}] banco {$tenants->databaseName($tenant)} inacessível; rode tenants:create-database {$tenant->key}.");

                continue;
            }

            $this->line("<info>[{$tenant->key}]</info> migrate");
            $code = $tenants->run($tenant, fn () => Artisan::call('migrate', [
                '--force' => (bool) $this->option('force'),
            ], $this->output));

            if ($code !== self::SUCCESS) {
                $status = $code;
            }
        }

        return $status;
    }
}
