<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulos por empresa viram sim/não explícito. Tudo numa transação: cria as colunas novas, grava em cada coluna nula o
 * estado efetivo de hoje (valor forçado ou, sem ele, o plano da assinatura ativa) e compara empresa a empresa, módulo a
 * módulo, antes e depois. Com qualquer diferença, lança erro e nada muda. O valor anterior fica em
 * `module_access_backup` para o rollback. Autossuficiente: não depende do código da aplicação.
 */
return new class extends Migration
{
    /** coluna => [chave do módulo no plano, vem do plano] */
    private const MODULES = [
        'nr1_access' => ['nr1', true],
        'strategic_calendar_access' => ['calendario_estrategico', true],
        'tasks_access' => ['tarefas', true],
        'rhid_access' => ['rhid', true],
        'denuncias_access' => ['denuncias', true],
        'sugestoes_access' => ['sugestoes', true],
        'feedbacks_access' => ['feedbacks', false],
        'ferias_access' => ['ferias', true],
        'desligamento_access' => ['desligamento', true],
        'acompanhamento_access' => ['acompanhamento', true],
        'metodologia_access' => ['metodologia', true],
    ];

    private const NEW_COLUMNS = ['nr1_access', 'sugestoes_access', 'metodologia_access'];

    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('companies', function (Blueprint $table) {
                foreach (self::NEW_COLUMNS as $column) {
                    $table->boolean($column)->nullable();
                }
                $table->json('module_access_backup')->nullable();
            });

            $before = [];
            foreach (DB::table('companies')->orderBy('id')->get() as $company) {
                $planKeys = $this->activePlanKeys((int) $company->id);
                $previous = [];
                $effective = [];
                foreach (self::MODULES as $column => [$key, $fromPlan]) {
                    $previous[$column] = $company->{$column} === null ? null : (bool) $company->{$column};
                    $effective[$column] = $previous[$column] ?? (! $fromPlan || in_array($key, $planKeys, true));
                }
                $before[$company->id] = $effective;

                DB::table('companies')->where('id', $company->id)->update($effective + [
                    'module_access_backup' => json_encode(['previous' => $previous, 'converted' => $effective]),
                ]);
            }

            $this->assertSameEffectiveState($before);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (DB::table('companies')->whereNotNull('module_access_backup')->get() as $company) {
                $backup = json_decode($company->module_access_backup, true);
                $restore = [];
                foreach (array_keys(self::MODULES) as $column) {
                    // Só volta ao valor anterior o que ninguém editou depois; o resto fica como o admin deixou.
                    if ($company->{$column} !== null && (bool) $company->{$column} === $backup['converted'][$column]) {
                        $restore[$column] = $backup['previous'][$column];
                    }
                }
                if ($restore !== []) {
                    DB::table('companies')->where('id', $company->id)->update($restore);
                }
            }

            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn([...self::NEW_COLUMNS, 'module_access_backup']);
            });
        });
    }

    /** @return list<string> chaves do plano da assinatura ativa mais recente */
    private function activePlanKeys(int $companyId): array
    {
        $planId = DB::table('subscriptions')
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->orderByDesc('created_at')
            ->value('plan_id');

        if ($planId === null) {
            return [];
        }

        return DB::table('module_plan')
            ->join('modules', 'modules.id', '=', 'module_plan.module_id')
            ->where('module_plan.plan_id', $planId)
            ->pluck('modules.key')
            ->all();
    }

    /** @param array<int, array<string, bool>> $before */
    private function assertSameEffectiveState(array $before): void
    {
        $differences = [];
        foreach (DB::table('companies')->orderBy('id')->get() as $company) {
            foreach (array_keys(self::MODULES) as $column) {
                $expected = $before[$company->id][$column] ?? null;
                $after = $company->{$column} === null ? null : (bool) $company->{$column};
                if ($after !== $expected) {
                    $differences[] = "empresa {$company->id}, {$column}: antes ".var_export($expected, true).', depois '.var_export($after, true);
                }
            }
        }

        if ($differences !== []) {
            throw new RuntimeException(
                'Conversão dos módulos abortada, nada foi alterado: o estado efetivo mudaria em '.count($differences).' caso(s). '
                .implode('; ', array_slice($differences, 0, 20))
            );
        }
    }
};
