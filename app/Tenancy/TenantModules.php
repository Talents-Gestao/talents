<?php

namespace App\Tenancy;

use Illuminate\Support\Str;

/**
 * Módulos do admin visíveis num inquilino (PRD 2.7). Sem a chave `modules` em config/tenants.php (a Talents), tudo
 * fica como sempre. Com a lista (PASSEG: companies, nr1, settings), o menu do admin mostra só esses módulos e as
 * demais rotas `admin.*` respondem 404, também para o Owner ({@see Middleware\RestrictTenantAdminModules}).
 *
 * A decisão é pelo nome da rota, não pelo módulo de permissão: o mesmo módulo de permissão cobre telas que ficam de
 * fora (ex.: Avaliações e Ponto usam `companies`). O painel /nr1 tem rotas próprias (`nr1.*`), fora do admin; aqui
 * entram só as rotas do admin que ele chama.
 */
final class TenantModules
{
    /** Rotas do admin de cada módulo visível (padrão do Str::is). */
    public const ROUTES = [
        // Clientes: cadastro da empresa e o que vive nela (Acessos, Colaboradores, Boas-vindas, NR-1 da empresa,
        // regulamento interno). Fora: Ponto (RHID), Avaliações, Leads, Diagnóstico e Contratos fechados.
        'companies' => [
            'admin.companies.*',
            'admin.colaboradores.*',
            'admin.regulamento-interno.*',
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

    /** Moldura do admin, sempre liberada: Home (redireciona para Clientes), avisos e notícias da barra superior. */
    public const SHELL_ROUTES = [
        'admin.dashboard',
        'admin.notices.*',
        'admin.news.*',
    ];

    /**
     * Módulos visíveis no inquilino corrente, ou null quando não há restrição (Talents).
     *
     * @return list<string>|null
     */
    public static function current(): ?array
    {
        $tenant = app(TenantManager::class)->current();
        $modules = config("tenants.tenants.{$tenant->key}.modules");

        return is_array($modules) ? array_values(array_map('strval', $modules)) : null;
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

    public static function allowsAdminRoute(?string $name): bool
    {
        $patterns = self::adminRoutePatterns();
        if ($patterns === null) {
            return true;
        }

        return $name !== null && Str::is($patterns, $name);
    }
}
