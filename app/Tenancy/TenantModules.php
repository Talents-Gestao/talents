<?php

namespace App\Tenancy;

use Illuminate\Support\Str;

/**
 * Módulos do admin num inquilino (PRD 2.7). Sem as chaves em config/tenants.php (a Talents), tudo fica como sempre.
 * Com elas (PASSEG): `allowed_modules` diz quais rotas `admin.*` existem (as demais respondem 404, também para o
 * Owner, {@see Middleware\RestrictTenantAdminModules}) e `menu` diz quais aparecem na barra lateral.
 *
 * A decisão é pelo nome da rota, não pelo módulo de permissão: o mesmo módulo de permissão cobre telas que ficam de
 * fora (ex.: Avaliações e Ponto usam `companies`). O painel /nr1 tem rotas próprias (`nr1.*`), fora do admin; aqui
 * entram só as rotas do admin que ele chama.
 */
final class TenantModules
{
    /** Rotas do admin de cada módulo (padrão do Str::is). */
    public const ROUTES = [
        // Gestão das empresas clientes: cadastro, lista, ficha, Acessos, contatos, boas-vindas do empresário e o NR-1
        // da empresa (campanhas, documentos, medidas). Fora: Colaboradores, Regulamento interno, Ponto (RHID),
        // métricas de ponto, metodologia (Voz do Time), Avaliações, Leads, Diagnóstico e Contratos fechados.
        'companies' => [
            'admin.companies.*',
        ],
        // NR-1: o que o painel /nr1 chama no admin (vídeos da campanha, questionário do modelo, oportunidades e
        // regras de soluções da etapa comercial do NR-1).
        'nr1' => [
            'admin.nr1-videos.*',
            'admin.nr1-opportunities.*',
            'admin.service-matches.*',
            'admin.survey-templates.questionnaire',
        ],
        // Configuração: Geral (com a aba Marca), Equipe e Empresa. Fora: Frases do dia, Processos e Certificados.
        'settings' => [
            'admin.settings.*',
            'admin.ai-settings.*',
            'admin.users.*',
            'admin.empresa-talents.*',
        ],
    ];

    /** Rotas que ficam fora mesmo dentro de um módulo liberado (módulos que o inquilino não tem). */
    public const EXCLUDED_ROUTES = [
        'admin.companies.rhid-metrics',
        'admin.companies.methodology-templates.*',
    ];

    /** Moldura do admin, sempre liberada: Home (redireciona para a tela inicial), avisos e notícias da barra superior. */
    public const SHELL_ROUTES = [
        'admin.dashboard',
        'admin.notices.*',
        'admin.news.*',
    ];

    /**
     * Módulos liberados no inquilino corrente, ou null quando não há restrição (Talents).
     *
     * @return list<string>|null
     */
    public static function current(): ?array
    {
        return self::listFromConfig('allowed_modules');
    }

    /**
     * Módulos com item no menu do admin, ou null sem restrição. Sem `menu`, os mesmos de `allowed_modules`.
     *
     * @return list<string>|null
     */
    public static function menu(): ?array
    {
        if (! self::restricted()) {
            return null;
        }

        return self::listFromConfig('menu') ?? self::current();
    }

    /**
     * Módulos da empresa cliente que o inquilino edita, ou null sem restrição.
     *
     * @return list<string>|null
     */
    public static function companyModules(): ?array
    {
        return self::listFromConfig('company_modules');
    }

    /**
     * Módulos que toda empresa do inquilino tem, sem opção de desmarcar.
     *
     * @return list<string>
     */
    public static function requiredCompanyModules(): array
    {
        return self::listFromConfig('required_company_modules') ?? [];
    }

    public static function restricted(): bool
    {
        return self::current() !== null;
    }

    public static function has(string $module): bool
    {
        $modules = self::current();

        return $modules === null || in_array($module, $modules, true);
    }

    public static function inMenu(string $module): bool
    {
        $menu = self::menu();

        return $menu === null || in_array($module, $menu, true);
    }

    /**
     * Padrões de rota do admin liberados no inquilino corrente, ou null sem restrição.
     *
     * @return list<string>|null
     */
    public static function adminRoutePatterns(): ?array
    {
        $modules = self::current();
        if ($modules === null) {
            return null;
        }

        $patterns = self::SHELL_ROUTES;
        foreach ($modules as $module) {
            array_push($patterns, ...(self::ROUTES[$module] ?? []));
        }

        return array_values(array_unique($patterns));
    }

    /**
     * Padrões de rota recusados mesmo dentro de um módulo liberado, ou null sem restrição.
     *
     * @return list<string>|null
     */
    public static function excludedAdminRoutePatterns(): ?array
    {
        return self::restricted() ? self::EXCLUDED_ROUTES : null;
    }

    public static function allowsAdminRoute(?string $name): bool
    {
        $patterns = self::adminRoutePatterns();
        if ($patterns === null) {
            return true;
        }

        return $name !== null && Str::is($patterns, $name) && ! Str::is(self::EXCLUDED_ROUTES, $name);
    }

    /**
     * Rota da primeira tela do admin no inquilino restrito (null sem restrição: a Home de métricas).
     * NR-1 no menu → escolha da empresa no painel NR-1; senão, a lista de empresas.
     */
    public static function homeRouteName(): ?string
    {
        if (! self::restricted()) {
            return null;
        }

        if (self::inMenu('nr1') && self::has('nr1')) {
            return 'nr1.empresas';
        }

        return self::has('companies') ? 'admin.companies.index' : null;
    }

    /** @return list<string>|null */
    private static function listFromConfig(string $key): ?array
    {
        $tenant = app(TenantManager::class)->current();
        $list = config("tenants.tenants.{$tenant->key}.{$key}");

        return is_array($list) ? array_values(array_map('strval', $list)) : null;
    }
}
