<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Models\Survey;
use App\Models\User;

/**
 * Shell NR-1 (/nr1): quem vê o painel, quais seções e a decisão de acesso.
 *
 * Lado Talents: o Admin Talents (Owner) passa em tudo; o Usuário Talents segue a matriz do /admin (companies:view abre o
 * perfil Talents; só nr1_oportunidades:view abre o perfil Comercial, que vê só Oportunidades). Lado da empresa:
 * Administrador da empresa e Usuário, só a própria empresa, pela regra do módulo e pelas permissões concedidas. O
 * colaborador entra pelo link da campanha, sem login. O menu e as rotas usam a mesma
 * decisão (allows), então esconder o item nunca é a única barreira: a rota responde 403/404 igual.
 */
final class Nr1Shell
{
    /** Equipe Talents com acesso às empresas (companies:view; o Owner sempre): lado da consultoria, com escolha de empresa. */
    public const PROFILE_TALENTS = 'talents';

    /** Equipe Talents só com nr1_oportunidades:view: vê só a fila de Oportunidades. */
    public const PROFILE_COMERCIAL = 'comercial';

    /** Administrador da empresa e Usuário: lado da empresa, só a própria. */
    public const PROFILE_EMPRESA = 'empresa';

    public const PROFILE_COLABORADOR = 'colaborador';

    /** Âncora de «Soluções Talents» (título e os três serviços) no fim da Visão geral: destino de /nr1/solucoes para a Talents. */
    public const SOLUTIONS_ANCHOR = 'solucoes-talents';

    /** Âncora do bloco «Serviços que a empresa pode contratar» do Plano de ação: destino de /nr1/solucoes para a empresa. */
    public const SERVICES_ANCHOR = 'servicos-contrataveis';

    /** Seções na ordem do menu do protótipo: chave => [rótulo, ícone]. */
    public const SECTIONS = [
        // Ordem da sidebar: Visão geral, Resultados, Parecer, Plano de ação e, depois, as demais na ordem de antes.
        'visao-geral' => ['Visão geral', '◫'],
        'resultados' => ['Resultados', '▥'],
        // Parecer técnico, publicação e, por último, o Inventário de Riscos Psicossocial (V11 e modelo anterior).
        // A antiga seção «Documentos» foi incorporada aqui: /nr1/documentos só redireciona.
        'parecer' => ['Parecer', '✎'],
        'plano-de-acao' => ['Plano de ação', '☷'],
        'campanha' => ['Campanha NR-1', '▶'],
        'minha-jornada' => ['Minha jornada', '♡'],
        // As «Soluções Talents» (título e três serviços) ficam no fim da Visão geral e os serviços contratáveis no Plano de ação: /nr1/solucoes só redireciona.
        'oportunidades' => ['Oportunidades', '↗'],
    ];

    /** Seções do colaborador (link da campanha, sem login). «Minha jornada» só existe para ele. */
    public const COLLABORATOR_SECTIONS = ['campanha', 'minha-jornada'];

    /** Seções só da Talents: os pedidos comerciais reúnem todas as empresas. */
    private const TALENTS_ONLY_SECTIONS = ['oportunidades'];

    /**
     * Seções do lado da empresa (Administrador da empresa e Usuário), antes de conferir as permissões do módulo.
     *
     * @return list<string>
     */
    public static function companySections(): array
    {
        return array_values(array_filter(
            array_keys(self::SECTIONS),
            static fn (string $key) => $key !== 'minha-jornada' && ! in_array($key, self::TALENTS_ONLY_SECTIONS, true),
        ));
    }

    /**
     * Soluções («Soluções Talents» na Visão geral e «Serviços que a empresa pode contratar» no Plano de ação): Talents com
     * `methodology:view` (o Owner sempre); a empresa com `pesquisas:view`.
     */
    public static function canSeeSolutions(User $user, ?string $profile = null): bool
    {
        $profile ??= self::viewerFor($user);

        return match ($profile) {
            self::PROFILE_TALENTS => $user->canAccessAdmin(AdminPermissionModule::Methodology, PermissionAction::View),
            self::PROFILE_EMPRESA => $user->canAccess(PermissionModule::Pesquisas, PermissionAction::View),
            default => false,
        };
    }

    /**
     * Lado do painel que o usuário autenticado vê (colaborador não tem login: entra pelo link da campanha). Decide só
     * pelo perfil e pela matriz: Talents (companies:view; o Owner sempre), Comercial (só nr1_oportunidades:view) ou
     * empresa (Administrador da empresa ou Usuário). O revisor externo (fluxo removido em 04/12/2026) não vê o painel.
     */
    public static function viewerFor(User $user): ?string
    {
        if (! $user->isActive()) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            if ($user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View)) {
                return self::PROFILE_TALENTS;
            }

            return $user->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::View)
                ? self::PROFILE_COMERCIAL
                : null;
        }

        if ($user->belongsToCompany()) {
            return self::PROFILE_EMPRESA;
        }

        return null;
    }

    public static function allows(User $user, string $section, ?string $profile = null): bool
    {
        $profile ??= self::viewerFor($user);
        if ($profile === null || ! array_key_exists($section, self::SECTIONS)) {
            return false;
        }

        return match ($profile) {
            // Talents: todas as seções (a jornada é só do colaborador); Oportunidades pede nr1_oportunidades:view e as demais
            // companies:view (o Owner passa em tudo). Comercial: só Oportunidades.
            self::PROFILE_TALENTS => match ($section) {
                'minha-jornada' => false,
                'oportunidades' => $user->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::View),
                default => $user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View),
            },
            self::PROFILE_COMERCIAL => $section === 'oportunidades'
                && $user->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::View),
            // Mesmo módulo das rotas client antigas: plano = planos_acao; parecer (com o Inventário, que antes ficava em
            // Documentos) e painel/KPIs (visão geral e resultados leem o painel psicossocial) = relatorios; campanha =
            // pesquisas. Dentro do parecer, o plano do modelo anterior continua exigindo planos_acao; dentro do plano, o
            // bloco de Soluções continua exigindo pesquisas (canSeeSolutions).
            self::PROFILE_EMPRESA => in_array($section, self::companySections(), true) && $user->canAccess(match ($section) {
                'plano-de-acao' => PermissionModule::PlanosAcao,
                'parecer', 'visao-geral', 'resultados' => PermissionModule::Relatorios,
                default => PermissionModule::Pesquisas,
            }, PermissionAction::View),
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
        $profile = self::viewerFor($user);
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

    /** Seção em que o perfil abre: Oportunidades para o Comercial; Visão geral, ou a primeira que vê, para os demais. */
    public static function landingSection(User $user): ?string
    {
        $keys = array_column(self::sectionsFor($user), 'key');
        $preferred = self::viewerFor($user) === self::PROFILE_COMERCIAL ? 'oportunidades' : 'visao-geral';

        return in_array($preferred, $keys, true) ? $preferred : ($keys[0] ?? null);
    }

    /** Entrada «Oportunidades NR-1» do grupo Comercial do menu do Admin (Admin Talents). */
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

    /** Item «NR-1» de primeiro nível do menu do Admin: o Admin Talents. */
    public static function adminMenuUrl(?User $user): ?string
    {
        if ($user === null || self::viewerFor($user) !== self::PROFILE_TALENTS || self::landingSection($user) === null) {
            return null;
        }

        return route('nr1.index', absolute: false);
    }

    /** Tela de escolha de empresa do painel (só o Admin Talents). */
    public static function canPickCompany(User $user): bool
    {
        return self::viewerFor($user) === self::PROFILE_TALENTS && self::allows($user, 'visao-geral', self::PROFILE_TALENTS);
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
