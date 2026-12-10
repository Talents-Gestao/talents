<?php

declare(strict_types=1);

namespace App\Support\Companies;

use App\Models\Company;
use App\Models\Module;
use App\Models\Plan;
use App\Tenancy\TenantModules;

/**
 * Módulos da empresa cliente (PRD 2.4): cada empresa tem ou não tem cada um (coluna booleana em `companies`). O plano
 * só pré-preenche o formulário e o cadastro; depois de salvo, o valor é da empresa. Coluna nula (registro gravado
 * fora do formulário) ainda segue a assinatura ativa.
 */
final class CompanyModuleAccess
{
    /**
     * chave => coluna, rótulo, descrição e se vem do plano (os que não vêm nascem ligados).
     *
     * @var array<string, array{column: string, label: string, help: string, from_plan: bool}>
     */
    public const MODULES = [
        Module::KEY_NR1 => ['column' => 'nr1_access', 'label' => 'NR-1', 'help' => 'Pesquisas, plano de ação, relatórios, usuários, departamentos e cargos.', 'from_plan' => true],
        Module::KEY_CALENDARIO_ESTRATEGICO => ['column' => 'strategic_calendar_access', 'label' => 'Calendário estratégico', 'help' => 'Eventos e Rituais Talents.', 'from_plan' => true],
        Module::KEY_TAREFAS => ['column' => 'tasks_access', 'label' => 'Tarefas (Kanban)', 'help' => 'Quadros de tarefas.', 'from_plan' => true],
        Module::KEY_RHID => ['column' => 'rhid_access', 'label' => 'RHID / Ponto', 'help' => 'Integração com o ponto eletrônico.', 'from_plan' => true],
        Module::KEY_DENUNCIAS => ['column' => 'denuncias_access', 'label' => 'Canal de denúncias', 'help' => 'Denúncias anônimas.', 'from_plan' => true],
        Module::KEY_SUGESTOES => ['column' => 'sugestoes_access', 'label' => 'Sugestões e dúvidas', 'help' => 'Canal anônimo de sugestões.', 'from_plan' => true],
        Module::KEY_FEEDBACKS => ['column' => 'feedbacks_access', 'label' => 'Feedbacks internos', 'help' => 'Feedbacks entre líder e colaborador. Marcado por padrão.', 'from_plan' => false],
        Module::KEY_FERIAS => ['column' => 'ferias_access', 'label' => 'Férias', 'help' => 'Gestão de férias dos colaboradores.', 'from_plan' => true],
        Module::KEY_DESLIGAMENTO => ['column' => 'desligamento_access', 'label' => 'Pesquisa de Desligamento', 'help' => 'Entrevistas de desligamento.', 'from_plan' => true],
        Module::KEY_ACOMPANHAMENTO => ['column' => 'acompanhamento_access', 'label' => 'Acompanhamento', 'help' => 'Fases da contratação.', 'from_plan' => true],
        Module::KEY_METODOLOGIA => ['column' => 'metodologia_access', 'label' => 'Direcionamento Estratégico', 'help' => 'Pesquisas de satisfação (Voz do Time).', 'from_plan' => true],
    ];

    public static function enabled(Company $company, string $key): bool
    {
        $module = self::MODULES[$key];
        $value = $company->getAttribute($module['column']);

        if ($value !== null) {
            return (bool) $value;
        }

        return ! $module['from_plan'] || $company->subscriptionHasModuleKey($key);
    }

    /**
     * Módulos que o inquilino corrente deixa editar (PASSEG: só o NR-1; Talents: todos).
     *
     * @return list<string>
     */
    public static function editableKeys(): array
    {
        $allowed = TenantModules::companyModules();
        $keys = array_keys(self::MODULES);

        return $allowed === null ? $keys : array_values(array_intersect($keys, $allowed));
    }

    /**
     * Módulos que o inquilino corrente não deixa desligar (PASSEG: NR-1).
     *
     * @return list<string>
     */
    public static function requiredKeys(): array
    {
        return array_values(array_intersect(self::editableKeys(), TenantModules::requiredCompanyModules()));
    }

    /** @return list<array{key: string, label: string, help: string, from_plan: bool, required: bool}> */
    public static function options(): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => self::MODULES[$key]['label'],
            'help' => self::MODULES[$key]['help'],
            'from_plan' => self::MODULES[$key]['from_plan'],
            'required' => in_array($key, self::requiredKeys(), true),
        ], self::editableKeys());
    }

    /** @return array<string, bool> */
    public static function state(Company $company): array
    {
        $state = [];
        foreach (self::editableKeys() as $key) {
            $state[$key] = in_array($key, self::requiredKeys(), true) || self::enabled($company, $key);
        }

        return $state;
    }

    /**
     * Marcação inicial do cadastro, antes de escolher um plano.
     *
     * @return array<string, bool>
     */
    public static function newCompanyDefaults(): array
    {
        $restricted = TenantModules::companyModules() !== null;
        $defaults = [];
        foreach (self::editableKeys() as $key) {
            $defaults[$key] = $restricted || ! self::MODULES[$key]['from_plan'];
        }

        return $defaults;
    }

    /**
     * Colunas de uma empresa nova. Sem marcação enviada (ex.: conversão de lead), vale o plano. Num inquilino restrito,
     * o que ele não edita nasce desligado, o que edita nasce ligado e o obrigatório fica ligado mesmo que venha falso.
     *
     * @param  array<string, mixed>|null  $requested  chave => marcado
     * @return array<string, bool>
     */
    public static function columnsForNewCompany(?int $planId, ?array $requested): array
    {
        $restricted = TenantModules::companyModules() !== null;
        $editable = self::editableKeys();
        $planKeys = $planId ? (Plan::query()->find($planId)?->modules->pluck('key')->all() ?? []) : [];
        $columns = [];

        foreach (self::MODULES as $key => $module) {
            $default = $restricted || ! $module['from_plan'] || in_array($key, $planKeys, true);
            $columns[$module['column']] = in_array($key, self::requiredKeys(), true)
                || (in_array($key, $editable, true) && (bool) ($requested[$key] ?? $default));
        }

        return $columns;
    }

    /**
     * Colunas a gravar na edição: só os módulos que o inquilino edita; o resto enviado é ignorado. O obrigatório é
     * gravado ligado mesmo que venha falso ou não venha.
     *
     * @param  array<string, mixed>  $requested  chave => marcado
     * @return array<string, bool>
     */
    public static function columnsForUpdate(array $requested): array
    {
        $columns = [];
        foreach (self::editableKeys() as $key) {
            $required = in_array($key, self::requiredKeys(), true);
            if ($required || array_key_exists($key, $requested)) {
                $columns[self::MODULES[$key]['column']] = $required || (bool) $requested[$key];
            }
        }

        return $columns;
    }
}
