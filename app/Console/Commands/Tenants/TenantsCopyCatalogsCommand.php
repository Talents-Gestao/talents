<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Tenancy\Tenant;
use App\Tenancy\TenantCatalogs;
use App\Tenancy\TenantDb;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantTables;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Copia os catálogos da Talents (inquilino padrão) para outro inquilino no banco único, na ordem de
 * {@see TenantCatalogs}. Cada linha vira uma linha nova com o `tenant_key` do destino e id novo (os filhos recebem
 * os ids traduzidos). Tabela que já tem linhas no destino é pulada, com os filhos dela; tabela com `match_by` é
 * casada pela chave natural. Rodar de novo não duplica. Autoria e vínculos com empresa/usuário da Talents ficam
 * nulos; os arquivos dos catálogos vão para o disco do inquilino.
 *
 * Só LÊ linhas da Talents; só ESCREVE linhas do inquilino de destino.
 */
class TenantsCopyCatalogsCommand extends Command
{
    protected $signature = 'tenants:copy-catalogs
        {tenant : Inquilino de destino (ex.: passeg)}
        {--dry-run : Só mostra o que seria copiado}';

    protected $description = 'Copia os catálogos da Talents para um inquilino (só na criação)';

    /** @var array<string, array<int, int>> tabela → id na Talents → id no inquilino */
    private array $idMap = [];

    /** @var list<array{table: string, id: int, column: string, target: string, value: int}> */
    private array $deferred = [];

    public function handle(TenantManager $tenants): int
    {
        $target = $tenants->find((string) $this->argument('tenant'));
        if ($target === null || $target->isDefault) {
            $this->error('Informe um inquilino de destino que não seja o padrão (a Talents nunca recebe a cópia).');

            return self::INVALID;
        }
        $source = $tenants->default();

        $dryRun = (bool) $this->option('dry-run');
        $summary = [];

        $run = function () use ($tenants, $source, $target, $dryRun, &$summary): void {
            foreach (TenantCatalogs::tables() as $table => $spec) {
                $records = $tenants->run($source, fn () => $this->sourceRows($table, $spec));
                $summary[] = isset($spec['match_by'])
                    ? $this->copyMatching($tenants, $source, $target, $table, $spec, $records, $dryRun)
                    : $this->copyIntoEmpty($tenants, $source, $target, $table, $spec, $records, $dryRun);
            }

            if (! $dryRun) {
                $tenants->run($target, fn () => $this->restoreDeferred());
            }
        };

        $dryRun ? $run() : DB::transaction($run);

        $this->table(['Tabela', 'Linhas', 'Situação'], $summary);
        $this->info($dryRun ? 'Simulação concluída; nada foi gravado.' : "Catálogos copiados para {$target->name()}.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<array<string, mixed>>  $records
     * @return array{0: string, 1: int, 2: string}
     */
    private function copyIntoEmpty(TenantManager $tenants, Tenant $source, Tenant $target, string $table, array $spec, array $records, bool $dryRun): array
    {
        $existing = TenantTables::has($table)
            ? (int) $tenants->run($target, fn () => TenantDb::table($table)->count())
            : 0;
        if ($existing > 0) {
            $this->idMap[$table] = [];

            return [$table, 0, "pulada ({$existing} já no destino)"];
        }

        $this->idMap[$table] = [];
        if ($dryRun) {
            foreach ($records as $row) {
                $this->idMap[$table][(int) $row['id']] = (int) $row['id'];
            }
        } elseif ($records !== []) {
            $files = $this->readFiles($tenants, $source, $spec, $records);
            $tenants->run($target, function () use ($table, $spec, $records, $files, $target) {
                foreach ($records as $row) {
                    $this->idMap[$table][(int) $row['id']] = $this->insert($table, $spec, $row, $target);
                }
                $this->writeFiles($files);
            });
        }

        return [$table, count($records), $dryRun ? 'simulação' : 'copiada'];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<array<string, mixed>>  $records
     * @return array{0: string, 1: int, 2: string}
     */
    private function copyMatching(TenantManager $tenants, Tenant $source, Tenant $target, string $table, array $spec, array $records, bool $dryRun): array
    {
        $key = (string) $spec['match_by'];
        /** @var array<string, int> $existing */
        $existing = $tenants->run($target, fn () => TenantDb::table($table)->pluck('id', $key)
            ->mapWithKeys(fn ($id, $value) => [(string) $value => (int) $id])->all());

        $this->idMap[$table] = [];
        $missing = [];
        foreach ($records as $row) {
            $value = (string) $row[$key];
            if (isset($existing[$value])) {
                $this->idMap[$table][(int) $row['id']] = $existing[$value];
            } else {
                $missing[] = $row;
            }
        }

        if (! $dryRun && $missing !== []) {
            $files = $this->readFiles($tenants, $source, $spec, $missing);
            $tenants->run($target, function () use ($table, $spec, $missing, $files, $target) {
                foreach ($missing as $row) {
                    $this->idMap[$table][(int) $row['id']] = $this->insert($table, $spec, $row, $target);
                }
                $this->writeFiles($files);
            });
        }

        $matched = count($records) - count($missing);

        return [$table, count($missing), ($dryRun ? 'simulação: ' : '')."{$matched} já existiam, ".count($missing).' incluídas'];
    }

    /**
     * Linhas da Talents (TenantDb no contexto da Talents filtra por tenant_key; pontes seguem pelos pais).
     *
     * @param  array<string, mixed>  $spec
     * @return list<array<string, mixed>>
     */
    private function sourceRows(string $table, array $spec): array
    {
        $query = TenantDb::table($table)->orderBy('id');
        foreach ($spec['where_null'] ?? [] as $column) {
            $query->whereNull($column);
        }
        foreach ($spec['parents'] ?? [] as $column => $parent) {
            $query->whereIn($column, array_keys($this->idMap[$parent] ?? []));
        }
        foreach ($spec['optional_parents'] ?? [] as $column => $parent) {
            $query->where(fn ($q) => $q->whereNull($column)->orWhereIn($column, array_keys($this->idMap[$parent] ?? [])));
        }

        return $query->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * Grava a linha no destino: id novo, tenant_key do destino, ids dos pais traduzidos, vínculos com a Talents
     * nulos e referências adiadas guardadas para depois.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $row
     */
    private function insert(string $table, array $spec, array $row, Tenant $target): int
    {
        $sourceId = (int) $row['id'];
        unset($row['id']);

        if (array_key_exists('tenant_key', $row)) {
            $row['tenant_key'] = $target->key;
        }
        foreach (array_merge($spec['parents'] ?? [], $spec['optional_parents'] ?? []) as $column => $parent) {
            if ($row[$column] !== null) {
                $row[$column] = $this->idMap[$parent][(int) $row[$column]] ?? null;
            }
        }
        foreach ($spec['nullify'] ?? [] as $column) {
            $row[$column] = null;
        }
        foreach ($spec['deferred'] ?? [] as $column => $targetTable) {
            if ($row[$column] !== null) {
                $this->deferred[] = ['table' => $table, 'id' => $sourceId, 'column' => $column, 'target' => $targetTable, 'value' => (int) $row[$column]];
            }
            $row[$column] = null;
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    /** Grava as referências adiadas cujo alvo também foi copiado. */
    private function restoreDeferred(): void
    {
        foreach ($this->deferred as $reference) {
            $rowId = $this->idMap[$reference['table']][$reference['id']] ?? null;
            $targetId = $this->idMap[$reference['target']][$reference['value']] ?? null;
            if ($rowId !== null && $targetId !== null) {
                TenantDb::table($reference['table'])->where('id', $rowId)->update([$reference['column'] => $targetId]);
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
}
