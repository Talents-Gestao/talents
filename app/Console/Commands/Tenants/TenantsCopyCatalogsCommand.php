<?php

namespace App\Console\Commands\Tenants;

use App\Tenancy\Tenant;
use App\Tenancy\TenantCatalogs;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Copia os catálogos da Talents (inquilino padrão) para um inquilino novo: planos e módulos,
 * templates do NR-1, formulários de metodologia, modelos de feedback e de entrevista, calendário
 * estratégico, produtos, modelos de contrato e processos comerciais, modelos de tarefas, vídeos de
 * orientação, formas de pagamento e frases do dia. Mantém os ids (as referências entre catálogos
 * seguem válidas), zera autoria e vínculo com empresa/usuário da Talents e copia os arquivos.
 *
 * Só LÊ o banco e o disco da Talents; só ESCREVE no inquilino. Tabela que já tem linhas no
 * inquilino é pulada (a cópia é para a criação do inquilino; depois os catálogos são dele).
 */
class TenantsCopyCatalogsCommand extends Command
{
    protected $signature = 'tenants:copy-catalogs
        {tenant : Inquilino de destino (ex.: passeg)}
        {--dry-run : Só mostra o que seria copiado}';

    protected $description = 'Copia os catálogos da Talents para um inquilino (só na criação)';

    public function handle(TenantManager $tenants): int
    {
        $target = $tenants->find((string) $this->argument('tenant'));
        if ($target === null || $target->isDefault) {
            $this->error('Informe um inquilino de destino que não seja o padrão (a Talents nunca recebe a cópia).');

            return self::INVALID;
        }
        $source = $tenants->default();

        if (! $tenants->isAvailable($target)) {
            $this->error("O banco do inquilino {$target->key} não está pronto (tenants:create-database e tenants:migrate).");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $copiedIds = [];
        $rows = [];

        foreach (TenantCatalogs::tables() as $table => $spec) {
            $existing = $tenants->run($target, fn () => DB::table($table)->count());
            if ($existing > 0) {
                $rows[] = [$table, 0, "pulada ({$existing} já no destino)"];

                continue;
            }

            $records = $tenants->run($source, fn () => $this->sourceRows($table, $spec, $copiedIds));
            $copiedIds[$table] = array_values(array_filter(array_map(fn ($r) => $r['id'] ?? null, $records)));

            if (! $dry && $records !== []) {
                $files = $this->readFiles($tenants, $source, $spec, $records);
                $tenants->run($target, function () use ($table, $spec, $records, $files) {
                    $this->insert($table, $spec, $records);
                    $this->writeFiles($files);
                });
            }

            $rows[] = [$table, count($records), $dry ? 'simulação' : 'copiada'];
        }

        if (! $dry) {
            $tenants->run($target, fn () => $this->restoreDeferred($copiedIds));
            $tenants->run($target, fn () => $this->resetSequences(array_keys(TenantCatalogs::tables())));
        }

        $this->table(['Tabela', 'Linhas', 'Situação'], $rows);
        $this->info($dry ? 'Simulação concluída; nada foi gravado.' : "Catálogos copiados para {$target->name()}.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, list<int>>  $copiedIds
     * @return list<array<string, mixed>>
     */
    private function sourceRows(string $table, array $spec, array $copiedIds): array
    {
        $query = DB::table($table);
        foreach ($spec['where_null'] ?? [] as $column) {
            $query->whereNull($column);
        }
        foreach ($spec['parents'] ?? [] as $column => $parentTable) {
            $query->whereIn($column, $copiedIds[$parentTable] ?? []);
        }
        if (! ($spec['no_id'] ?? false)) {
            $query->orderBy('id');
        }

        return $query->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<array<string, mixed>>  $records
     */
    private function insert(string $table, array $spec, array $records): void
    {
        $nullify = array_merge($spec['nullify'] ?? [], $spec['deferred'] ?? []);
        foreach (array_chunk($records, 200) as $chunk) {
            DB::table($table)->insert(array_map(function (array $row) use ($nullify) {
                foreach ($nullify as $column) {
                    if (array_key_exists($column, $row)) {
                        $row[$column] = null;
                    }
                }

                return $row;
            }, $chunk));
        }
    }

    /**
     * Referências adiadas (auto-referência e ciclo, ex.: versão corrente do modelo de feedback):
     * gravadas depois que todas as linhas existem, só quando o alvo também foi copiado.
     *
     * @param  array<string, list<int>>  $copiedIds
     */
    private function restoreDeferred(array $copiedIds): void
    {
        foreach (TenantCatalogs::tables() as $table => $spec) {
            foreach ($spec['deferred'] ?? [] as $column => $targetTable) {
                // $spec['deferred'] é lista de colunas; o alvo vem de deferred_targets.
            }
            foreach ($spec['deferred_targets'] ?? [] as $column => $targetTable) {
                $ids = $copiedIds[$table] ?? [];
                if ($ids === []) {
                    continue;
                }
                $values = app(TenantManager::class)->run(app(TenantManager::class)->default(), fn () => DB::table($table)
                    ->whereIn('id', $ids)->whereNotNull($column)->pluck($column, 'id')->all());
                foreach ($values as $id => $value) {
                    if (in_array((int) $value, $copiedIds[$targetTable] ?? [], true)) {
                        DB::table($table)->where('id', $id)->update([$column => $value]);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<array<string, mixed>>  $records
     * @return list<array{disk: string, path: string, contents: string}>
     */
    private function readFiles(TenantManager $tenants, Tenant $source, array $spec, array $records): array
    {
        $files = [];
        foreach ($spec['files'] ?? [] as $pathColumn => $diskSpec) {
            foreach ($records as $row) {
                $path = $row[$pathColumn] ?? null;
                if (! is_string($path) || $path === '') {
                    continue;
                }
                $disk = str_starts_with($diskSpec, 'column:') ? (string) ($row[substr($diskSpec, 7)] ?? 'local') : $diskSpec;
                $contents = $tenants->run($source, fn () => Storage::disk($disk)->exists($path) ? Storage::disk($disk)->get($path) : null);
                if ($contents !== null) {
                    $files[] = ['disk' => $disk, 'path' => $path, 'contents' => $contents];
                }
            }
        }

        return $files;
    }

    /**
     * @param  list<array{disk: string, path: string, contents: string}>  $files
     */
    private function writeFiles(array $files): void
    {
        foreach ($files as $file) {
            Storage::disk($file['disk'])->put($file['path'], $file['contents']);
        }
    }

    /**
     * @param  list<string>  $tables
     */
    private function resetSequences(array $tables): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        foreach ($tables as $table) {
            if (TenantCatalogs::tables()[$table]['no_id'] ?? false) {
                continue;
            }
            DB::statement("select setval(pg_get_serial_sequence('\"{$table}\"', 'id'), coalesce((select max(id) from \"{$table}\"), 0) + 1, false)");
        }
    }
}
