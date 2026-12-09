<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Module;
use App\Models\Plan;
use App\Models\TenantAccessAuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Copia os catálogos da Talents (inquilino padrão) para outro inquilino no banco único, na ordem de
 * {@see TenantCatalogs}. Cada linha vira uma linha nova com o `tenant_key` do destino e id novo (os filhos recebem
 * os ids traduzidos). Tabela que já tem linhas no destino é pulada, com os filhos dela; tabela com `match_by` é
 * casada pela chave natural. Rodar de novo não duplica. Autoria e vínculos com empresa/usuário da Talents ficam
 * nulos; os arquivos dos catálogos vão para o disco do inquilino.
 *
 * Só LÊ linhas da Talents; só ESCREVE linhas do inquilino de destino. Usada pelo comando `tenants:copy-catalogs`
 * (todos os catálogos) e, uma vez por inquilino, pela rotina agendada `tenants:provision-accesses`
 * ({@see ensureAutomatic()}: só os catálogos do NR-1).
 */
final class TenantCatalogCopier
{
    /**
     * Catálogos copiados sozinhos para o inquilino novo: planos (com os módulos), modelos e instrumentos de
     * pesquisa NR-1 com as versões, vídeos de orientação e regras fator NR-1 → serviço. Nada de cliente, venda,
     * financeiro ou Acesso.
     */
    public const AUTOMATIC_TABLES = [
        'plans',
        'module_plan',
        'survey_templates',
        'survey_template_sections',
        'survey_template_questions',
        'survey_instrument_versions',
        'nr1_orientation_videos',
        'nr1_service_matches',
    ];

    /** Plano criado no inquilino quando nenhum plano copiado inclui o NR-1 (sem ele, nenhuma empresa usa o NR-1). */
    public const NR1_PLAN_NAME = 'NR-1';

    /** @var array<string, array<int, int>> tabela → id na Talents → id no inquilino */
    private array $idMap = [];

    /** @var list<array{table: string, id: int, column: string, target: string, value: int}> */
    private array $deferred = [];

    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * Copia as tabelas de catálogo (todas, ou só $only, na ordem de TenantCatalogs) para $target.
     *
     * @param  list<string>|null  $only
     * @return list<array{0: string, 1: int, 2: string}> tabela, linhas, situação
     */
    public function copy(Tenant $target, ?array $only = null, bool $dryRun = false): array
    {
        if ($target->isDefault) {
            throw new \InvalidArgumentException('A Talents nunca recebe a cópia de catálogos.');
        }
        $source = $this->tenants->default();
        $this->idMap = [];
        $this->deferred = [];
        $summary = [];

        $run = function () use ($source, $target, $only, $dryRun, &$summary): void {
            foreach (TenantCatalogs::tables() as $table => $spec) {
                if ($only !== null && ! in_array($table, $only, true)) {
                    continue;
                }
                $records = $this->tenants->run($source, fn () => $this->sourceRows($table, $spec));
                $summary[] = isset($spec['match_by'])
                    ? $this->copyMatching($this->tenants, $source, $target, $table, $spec, $records, $dryRun)
                    : $this->copyIntoEmpty($this->tenants, $source, $target, $table, $spec, $records, $dryRun);
            }

            if (! $dryRun) {
                $this->tenants->run($target, fn () => $this->restoreDeferred());
            }
        };

        $dryRun ? $run() : DB::transaction($run);

        return $summary;
    }

    /**
     * Rotina agendada (no inquilino padrão): para cada outro inquilino que ainda não recebeu, copia os catálogos do
     * NR-1 ({@see AUTOMATIC_TABLES}), garante um plano com o módulo NR-1 e registra na auditoria. Uma vez por
     * inquilino (a auditoria marca); falha fica no log e na auditoria e a próxima rodada tenta de novo.
     *
     * @return array<string, string> inquilino → resultado (copied|failed)
     */
    public function ensureAutomatic(): array
    {
        if (! $this->tenants->current()->isDefault) {
            return [];
        }

        $results = [];
        foreach ($this->tenants->others() as $target) {
            $done = TenantAccessAuditLog::query()
                ->where('action', TenantAccessAuditLog::ACTION_CATALOGS_COPIED)
                ->where('target_tenant', $target->key)
                ->exists();
            if ($done) {
                continue;
            }

            try {
                $summary = $this->copy($target, self::AUTOMATIC_TABLES);
                $nr1Plan = $this->tenants->run($target, fn () => $this->ensureNr1Plan());
                $this->audit($target, TenantAccessAuditLog::ACTION_CATALOGS_COPIED, [
                    'tables' => array_map(fn (array $row) => ['table' => $row[0], 'rows' => $row[1], 'status' => $row[2]], $summary),
                    'nr1_plan' => $nr1Plan,
                ]);
                $results[$target->key] = 'copied';
            } catch (\Throwable $e) {
                Log::error('Cópia automática de catálogos falhou', ['tenant' => $target->key, 'error' => $e->getMessage()]);
                $this->audit($target, TenantAccessAuditLog::ACTION_FAILED, ['step' => 'catalogs', 'error' => $e->getMessage()]);
                $results[$target->key] = 'failed';
            }
        }

        return $results;
    }

    /**
     * No inquilino corrente: devolve o plano ativo que já tem o módulo NR-1 ou cria um («NR-1», só com ele).
     *
     * @return array{id: int, name: string, created: bool}
     */
    private function ensureNr1Plan(): array
    {
        $existing = Plan::query()
            ->where('is_active', true)
            ->whereHas('modules', fn ($q) => $q->where('key', Module::KEY_NR1))
            ->orderBy('id')
            ->first();
        if ($existing !== null) {
            return ['id' => $existing->id, 'name' => $existing->name, 'created' => false];
        }

        // modules é global (seed do TalentsSeeder); mesmo registro do seeder quando o banco ainda não o tem.
        $module = Module::query()->firstOrCreate(
            ['key' => Module::KEY_NR1],
            ['name' => 'NR-1 Riscos psicossociais', 'description' => 'Pesquisas e PGR'],
        );
        $slug = Plan::query()->where('slug', 'nr-1')->exists() ? 'nr-1-'.now()->format('YmdHis') : 'nr-1';
        $plan = Plan::query()->create(['name' => self::NR1_PLAN_NAME, 'slug' => $slug, 'is_active' => true]);
        $plan->modules()->attach($module->id);

        return ['id' => $plan->id, 'name' => $plan->name, 'created' => true];
    }

    /** @param array<string, mixed> $details */
    private function audit(Tenant $target, string $action, array $details): void
    {
        TenantAccessAuditLog::query()->create([
            'target_tenant' => $target->key,
            'action' => $action,
            'details' => $details,
        ]);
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
