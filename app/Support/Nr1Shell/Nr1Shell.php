<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\UserRole;
use App\Models\Survey;
use App\Models\User;
use App\Services\Psychosocial\DocumentShareService;

/**
 * Shell NR-1 (/nr1): perfis, matriz de seções por perfil (contrato do HTML aprovado) e a decisão de acesso.
 *
 * A matriz diz o que o perfil PODE ver; a decisão final (allows) também confere a permissão real do usuário
 * (matriz de admin, módulos da empresa, revisão externa ligada). O menu e as rotas usam a mesma decisão, então
 * esconder o item nunca é a única barreira: a rota responde 403/404 igual.
 */
final class Nr1Shell
{
    public const PROFILE_TALENTS = 'talents';

    public const PROFILE_EMPRESA = 'empresa';

    public const PROFILE_COMERCIAL = 'comercial';

    public const PROFILE_PASSEG = 'passeg';

    public const PROFILE_COLABORADOR = 'colaborador';

    /** Âncora de «Soluções Talents» (título e os três serviços) no fim da Visão geral: destino de /nr1/solucoes para a Talents. */
    public const SOLUTIONS_ANCHOR = 'solucoes-talents';

    /** Âncora do bloco «Serviços que a empresa pode contratar» do Plano de ação: destino de /nr1/solucoes para a empresa. */
    public const SERVICES_ANCHOR = 'servicos-contrataveis';

    /** Seções na ordem do menu do protótipo: chave => [rótulo, ícone]. */
    public const SECTIONS = [
        // Ordem da sidebar: Visão geral, Resultados, Parecer, Plano de ação e, depois, as demais na ordem de antes.
        'visao-geral' => ['Visão geral', '◫'],
        'resultados' => ['Resultados da pesquisa', '▥'],
        // Parecer técnico, publicação e, por último, o Inventário de Riscos Psicossocial (V11 e modelo anterior).
        // A antiga seção «Documentos» foi incorporada aqui: /nr1/documentos só redireciona.
        'parecer' => ['Parecer', '✎'],
        'plano-de-acao' => ['Plano de ação', '☷'],
        'campanha' => ['Campanha NR-1', '▶'],
        'minha-jornada' => ['Minha jornada', '♡'],
        // As «Soluções Talents» (título e três serviços) ficam no fim da Visão geral e os serviços contratáveis no Plano de ação: /nr1/solucoes só redireciona.
        'oportunidades' => ['Oportunidades', '↗'],
    ];

    /** PERMISSIONS do HTML aprovado (colaborador: Campanha NR-1 e Minha jornada, conforme a diretriz do produto). */
    public const MATRIX = [
        self::PROFILE_TALENTS => ['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'campanha', 'oportunidades'],
        self::PROFILE_EMPRESA => ['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'campanha'],
        // Revisor externo (desligado): a entrada leva direto a /revisao.
        self::PROFILE_PASSEG => ['parecer'],
        self::PROFILE_COMERCIAL => ['oportunidades'],
        self::PROFILE_COLABORADOR => ['campanha', 'minha-jornada'],
    ];

    /**
     * Soluções («Soluções Talents» na Visão geral e «Serviços que a empresa pode contratar» no Plano de ação): as mesmas permissões da antiga seção (Talents com
     * `methodology:view`; empresa com `pesquisas:view`).
     */
    public static function canSeeSolutions(User $user, ?string $profile = null): bool
    {
        $profile ??= self::profileFor($user);

        return match ($profile) {
            self::PROFILE_TALENTS => $user->canAccessAdmin(AdminPermissionModule::Methodology, PermissionAction::View),
            self::PROFILE_EMPRESA => $user->canAccess(PermissionModule::Pesquisas, PermissionAction::View),
            default => false,
        };
    }

    /** Perfil do usuário autenticado no shell (colaborador não tem login: entra pelo link da campanha). */
    public static function profileFor(User $user): ?string
    {
        if (! $user->isActive()) {
            return null;
        }

        if ($user->role === UserRole::ExternalReviewer) {
            return self::PROFILE_PASSEG;
        }

        if ($user->isSuperAdmin()) {
            if ($user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View)) {
                return self::PROFILE_TALENTS;
            }

            return $user->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::View)
                ? self::PROFILE_COMERCIAL
                : null;
        }

        if (in_array($user->role, [UserRole::CompanyAdmin, UserRole::CompanyUser], true)) {
            return self::PROFILE_EMPRESA;
        }

        return null;
    }

    public static function allows(User $user, string $section, ?string $profile = null): bool
    {
        $profile ??= self::profileFor($user);
        if ($profile === null || ! in_array($section, self::MATRIX[$profile] ?? [], true)) {
            return false;
        }

        return match ($profile) {
            self::PROFILE_TALENTS, self::PROFILE_COMERCIAL => match ($section) {
                'oportunidades' => $user->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::View),
                default => $user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View),
            },
            // Mesmo módulo das rotas client antigas: plano = planos_acao; parecer (com o Inventário, que antes ficava em
            // Documentos) e painel/KPIs (visão geral e resultados leem o painel psicossocial) = relatorios; campanha =
            // pesquisas. Dentro do parecer, o plano do modelo anterior continua exigindo planos_acao; dentro do plano, o
            // bloco de Soluções continua exigindo pesquisas (canSeeSolutions).
            self::PROFILE_EMPRESA => $user->canAccess(match ($section) {
                'plano-de-acao' => PermissionModule::PlanosAcao,
                'parecer', 'visao-geral', 'resultados' => PermissionModule::Relatorios,
                default => PermissionModule::Pesquisas,
            }, PermissionAction::View),
            self::PROFILE_PASSEG => DocumentShareService::enabled(),
            default => false,
        };
    }

    /**
     * Itens do menu do usuário, na ordem do protótipo.
     *
     * @return list<array{key: string, label: string, icon: string}>
     */
    public static function sectionsFor(User $user): array
    {
        $profile = self::profileFor($user);
        if ($profile === null) {
            return [];
        }

        $items = [];
        foreach (self::SECTIONS as $key => [$label, $icon]) {
            if (self::allows($user, $key, $profile)) {
                $items[] = ['key' => $key, 'label' => $label, 'icon' => $icon];
            }
        }

        return $items;
    }

    /** Seção em que o perfil abre (Parecer para a PASSEG, que segue para /revisao; Oportunidades para o Comercial). */
    public static function landingSection(User $user): ?string
    {
        $profile = self::profileFor($user);
        $keys = array_column(self::sectionsFor($user), 'key');
        $preferred = match ($profile) {
            self::PROFILE_PASSEG => 'parecer',
            self::PROFILE_COMERCIAL => 'oportunidades',
            default => 'visao-geral',
        };

        return in_array($preferred, $keys, true) ? $preferred : ($keys[0] ?? null);
    }

    /** Entrada «Oportunidades NR-1» do grupo Comercial do menu do Admin (permissão nr1_oportunidades:view). */
    public static function opportunitiesMenuUrl(?User $user): ?string
    {
        if ($user === null || ! $user->isSuperAdmin() || ! self::allows($user, 'oportunidades')) {
            return null;
        }

        return route('nr1.oportunidades', absolute: false);
    }

    /** Seção do painel com a empresa e a campanha em foco (a empresa ignora `empresa`: só enxerga a própria). */
    public static function campaignUrl(string $section, Survey $survey): string
    {
        return route('nr1.'.$section, ['empresa' => $survey->company_id, 'campanha' => $survey->id]);
    }

    /** Onde o parecer, a publicação e o Inventário vivem, nos dois modelos: a seção «Parecer». */
    public static function parecerUrl(Survey $survey): string
    {
        return self::campaignUrl('parecer', $survey);
    }

    /**
     * Item «NR-1» de primeiro nível do menu do Admin: só o perfil Talents (companies:view). O perfil só-Comercial entra
     * por «Oportunidades NR-1» no grupo Comercial.
     */
    public static function adminMenuUrl(?User $user): ?string
    {
        if ($user === null || ! $user->isSuperAdmin() || self::profileFor($user) !== self::PROFILE_TALENTS || self::landingSection($user) === null) {
            return null;
        }

        return route('nr1.index', absolute: false);
    }

    /** Tela de escolha de empresa do painel (só o perfil Talents com acesso à Visão geral). */
    public static function canPickCompany(User $user): bool
    {
        return self::profileFor($user) === self::PROFILE_TALENTS && self::allows($user, 'visao-geral', self::PROFILE_TALENTS);
    }

    /** URL do item único «NR-1» do menu principal, ou null (sem acesso). */
    public static function menuUrl(?User $user): ?string
    {
        if ($user === null || self::landingSection($user) === null) {
            return null;
        }

        return route('nr1.index', absolute: false);
    }
}
