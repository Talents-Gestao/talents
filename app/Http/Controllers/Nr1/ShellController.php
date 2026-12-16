<?php

declare(strict_types=1);

namespace App\Http\Controllers\Nr1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PsychosocialAccessLog;
use App\Models\Survey;
use App\Models\SurveyMethodVersion;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Services\Psychosocial\ReviewRoundService;
use App\Services\PsychosocialDashboardBuilder;
use App\Services\SurveyPublicEntry;
use App\Support\Companies\PassegMark;
use App\Support\Nr1GroupPrivacy;
use App\Support\Nr1ServiceCards;
use App\Support\Nr1Shell\Nr1CampaignStart;
use App\Support\Nr1Shell\Nr1Shell;
use App\Support\Nr1Shell\Nr1ShellCampaignStatus;
use App\Support\Nr1Shell\Nr1ShellCompanyPicker;
use App\Support\Nr1Shell\Nr1ShellContext;
use App\Support\Nr1Shell\Nr1ShellLegacy;
use App\Support\Nr1Shell\Nr1ShellPageData;
use App\Support\Nr1Shell\Nr1ShellPreview;
use App\Support\Nr1Shell\Nr1ShellStageD;
use App\Support\SurveyPublicationGate;
use App\Tenancy\CrossTenantReader;
use App\Tenancy\TenantBrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Shell NR-1 (/nr1): navegação e apresentação próprias. Não recalcula nada: lê PsychosocialDashboardBuilder, o gate de
 * publicação e a matriz de permissões.
 */
class ShellController extends Controller
{
    private const PROFILE_LABELS = [
        Nr1Shell::PROFILE_TALENTS => 'Talents · Consultoria',
        Nr1Shell::PROFILE_EMPRESA => 'Empresa · Gestor',
        Nr1Shell::PROFILE_COMERCIAL => 'Talents · Comercial',
        Nr1Shell::PROFILE_COLABORADOR => 'Colaborador',
    ];

    /** Fora do menu de Talents/Empresa: questionário, participação e dimensões passam a viver na Visão geral. */
    private const HIDDEN_FROM_MENU = ['campanha'];

    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();
        $section = $user ? Nr1Shell::landingSection($user) : null;
        abort_if($section === null, 403);

        // Talents sem empresa em foco (nem na sessão) e com mais de uma empresa: escolhe antes de abrir o painel.
        if (Nr1Shell::profileFor($user) === Nr1Shell::PROFILE_TALENTS && $section !== 'oportunidades'
            && ! Nr1ShellContext::hasTalentsFocus($request) && count(Nr1ShellContext::companiesForPicker()) !== 1) {
            return redirect()->route('nr1.empresas');
        }

        return redirect()->route('nr1.'.$section, $request->query());
    }

    /** Escolha de empresa do painel (Talents): nome e quantidade de campanhas NR-1, com busca na própria tela. */
    public function companies(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null && Nr1Shell::canPickCompany($user), 403);

        // Trocar empresa: solta o foco da sessão para a escolha seguinte não «voltar» à empresa anterior.
        Nr1ShellContext::clearTalentsFocus($request);

        return Inertia::render('Nr1/Companies', [
            'canCreateCampaign' => Nr1CampaignStart::allowedFor($user),
            // Adiado: a tela abre com o skeleton e recebe os cartões em seguida (com estado de erro se falhar).
            'companies' => Inertia::defer(fn () => Nr1ShellCompanyPicker::cardsFor($user)),
            'recentIds' => Nr1ShellContext::recentCompanyIds($request),
        ]);
    }

    /** Empresas do seletor «Criar nova pesquisa» (JSON, carregado quando o seletor abre). */
    public function campaignCompanies(Request $request): JsonResponse
    {
        abort_unless(Nr1CampaignStart::allowedFor($request->user()), 403);

        return response()->json(['companies' => Nr1CampaignStart::companiesFor($request->user())]);
    }

    public function show(Request $request, string $section, Nr1ShellPageData $pages): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = Nr1Shell::profileFor($user);
        abort_unless($profile !== null && Nr1Shell::allows($user, $section, $profile), 403);

        $context = Nr1ShellContext::resolve($request, $user, $profile);

        return Inertia::render('Nr1/Section', [
            'shell' => [
                'profile' => $profile,
                'profileLabel' => self::PROFILE_LABELS[$profile],
                'menu' => array_values(array_map(
                    fn (array $item) => $item + ['href' => $this->sectionHref($item['key'], $context)],
                    array_filter(
                        Nr1Shell::sectionsFor($user),
                        fn (array $item) => ! in_array($item['key'], self::HIDDEN_FROM_MENU, true),
                    ),
                )),
                'current' => $section,
                'pickerUrl' => Nr1Shell::canPickCompany($user) ? route('nr1.empresas', absolute: false) : null,
                'backUrl' => match (true) {
                    $profile === Nr1Shell::PROFILE_EMPRESA => route('client.dashboard'),
                    $profile === Nr1Shell::PROFILE_TALENTS && $context->company !== null => route('admin.companies.show', $context->company),
                    default => route('admin.dashboard'),
                },
                'backLabel' => match (true) {
                    $profile === Nr1Shell::PROFILE_EMPRESA, $profile === Nr1Shell::PROFILE_TALENTS && $context->company !== null => '← Voltar à empresa',
                    default => '← Voltar ao '.TenantBrand::name(),
                },
                'preview' => $profile === Nr1Shell::PROFILE_TALENTS ? $this->previewLinks($context->company, $context->survey) : null,
            ],
            'context' => $this->contextPayload($context, $profile),
            'section' => $this->sectionPayload($request, $pages, $user, $profile, $section, $context->company, $context->survey),
        ]);
    }

    /**
     * «Ver como o cliente» (só Talents, somente leitura): a seção montada exatamente como para o gestor da empresa
     * (perfil Empresa, mesmos presenters e regras), com um gestor simulado em memória. Não grava nada: sem trilha de
     * acesso, sem foco de empresa na sessão. Campanha ainda não publicada: o conteúdo vem como ficará, com o aviso.
     */
    public function preview(Request $request, string $section, Nr1ShellPageData $pages): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Nr1Shell::profileFor($user) === Nr1Shell::PROFILE_TALENTS && Nr1Shell::allows($user, $section, Nr1Shell::PROFILE_TALENTS), 403);
        abort_unless(in_array($section, Nr1ShellPreview::sections(), true), 404);

        $data = $request->validate([
            'empresa' => ['required', 'integer'],
            'campanha' => ['required', 'integer'],
        ]);
        $survey = Survey::query()->where('company_id', $data['empresa'])->findOrFail($data['campanha']);
        $company = $survey->company()->firstOrFail();

        return response()->json($this->clientViewPayload($request, $pages, $company, $survey, $section));
    }

    /**
     * Cliente de outro inquilino (a Talents vendo um cliente da PASSEG), somente leitura: a página lista todas as campanhas
     * da empresa no inquilino dono (rascunho, em coleta, em revisão, publicada) e abre o painel como o gestor da empresa o vê (mesmo caminho da prévia).
     */
    public function foreign(Request $request, int $empresa, CrossTenantReader $reader): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($reader->allowedFor($user) && Nr1Shell::canPickCompany($user), 403);
        $company = $reader->foreignCompany($empresa);
        abort_if($company === null, 404);

        // Todas as campanhas da empresa no inquilino dono (rascunho, em coleta, em revisão, publicada), só identificação.
        $campaigns = $reader->readAs($company, fn (Company $own) => array_map(
            fn (array $campaign) => array_intersect_key($campaign, array_flip(['id', 'title', 'year', 'period', 'status'])),
            Nr1ShellCompanyPicker::campaignsFor((int) $own->id),
        ));

        $menu = array_map(fn (string $key) => [
            'key' => $key,
            'label' => Nr1Shell::SECTIONS[$key][0],
            'icon' => Nr1Shell::SECTIONS[$key][1],
            'allowed' => true,
        ], Nr1ShellPreview::sections());

        $origin = (string) $company->getAttribute('tenant_key');

        return Inertia::render('Nr1/ForeignCompany', [
            'company' => ['id' => (int) $company->id, 'name' => (string) $company->name],
            'origin' => ['key' => $origin, 'label' => $reader->label($origin)],
            'managedByLabel' => CrossTenantReader::MANAGED_BY,
            'campaignNotice' => CrossTenantReader::CAMPAIGN_NOTICE,
            'menu' => $menu,
            'selected' => (int) $request->query('campanha', 0) ?: null,
            'campaigns' => array_map(fn (array $campaign) => $campaign + [
                'links' => collect(Nr1ShellPreview::sections())->mapWithKeys(fn (string $key) => [
                    $key => route('nr1.foreign.section', ['empresa' => $company->id, 'section' => $key, 'campanha' => $campaign['id']]),
                ])->all(),
            ], $campaigns),
            'companyUrl' => route('admin.companies.foreign.show', $company->id),
        ]);
    }

    /** Seção do painel de um cliente de outro inquilino (JSON, o mesmo formato da prévia), qualquer campanha. */
    public function foreignSection(Request $request, int $empresa, string $section, Nr1ShellPageData $pages, CrossTenantReader $reader): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($reader->allowedFor($user) && Nr1Shell::canPickCompany($user), 403);
        abort_unless(in_array($section, Nr1ShellPreview::sections(), true), 404);
        $company = $reader->foreignCompany($empresa);
        abort_if($company === null, 404);
        $campanha = (int) $request->validate(['campanha' => ['required', 'integer']])['campanha'];

        $payload = $reader->readAs($company, function (Company $own) use ($request, $pages, $section, $campanha) {
            // Qualquer campanha da empresa no inquilino dono, montada como o gestor da empresa a vê (mesmos presenters,
            // anonimato e grupo mínimo); nada é gravado.
            $survey = Survey::query()->where('company_id', $own->id)->findOrFail($campanha);

            return $this->clientViewPayload($request, $pages, $own, $survey, $section, passeg: true);
        });

        return response()->json($payload);
    }

    /**
     * A seção montada como para o gestor da empresa (perfil Empresa, gestor simulado em memória), sem gravar nada.
     *
     * @return array<string, mixed>
     */
    private function clientViewPayload(Request $request, Nr1ShellPageData $pages, Company $company, Survey $survey, string $section, ?bool $passeg = null): array
    {
        $viewer = Nr1ShellPreview::viewerFor($company);
        $asClient = Nr1ShellPreview::requestAs($request, $viewer);
        $profile = Nr1Shell::PROFILE_EMPRESA;
        $published = SurveyPublicationGate::allows($survey);
        $respondents = SurveyResponse::query()->where('survey_id', $survey->id)->whereNotNull('completed_at')->count();
        $insufficient = $this->sampleHidden($survey, $respondents, $profile);

        $menu = array_map(fn (string $key) => [
            'key' => $key,
            'label' => Nr1Shell::SECTIONS[$key][0],
            'icon' => Nr1Shell::SECTIONS[$key][1],
            'href' => route('nr1.'.$key, ['campanha' => $survey->id], absolute: false),
            'allowed' => Nr1Shell::allows($viewer, $key, $profile),
        ], Nr1ShellPreview::sections());

        $payload = [
            'menu' => $menu,
            'current' => $section,
            'published' => $published,
            'context' => [
                // Só o painel somente leitura de cliente lido da PASSEG leva a cor (verde); a prévia «como o cliente» não.
                'company' => ['id' => $company->id, 'name' => $company->name] + ($passeg === null ? [] : ['passeg' => $passeg]),
                'survey' => [
                    'id' => $survey->id,
                    'title' => $survey->title,
                    'year' => ($survey->starts_at ?? $survey->created_at)?->year,
                    'respondents' => $insufficient ? null : $respondents,
                    'insufficientSample' => $insufficient,
                    'published' => $published,
                ],
                'awaitingPublication' => false,
                'collaborator' => false,
            ],
            'section' => null,
            'unavailable' => null,
        ];

        // Seção que o gestor da empresa não abre (módulo não habilitado no plano): a mesma recusa da rota, explicada.
        if (! Nr1Shell::allows($viewer, $section, $profile)) {
            return ['unavailable' => 'O cliente não tem acesso a esta seção: o módulo correspondente não está habilitado no plano da empresa.'] + $payload;
        }

        try {
            $payload['section'] = $this->sectionPayload($asClient, $pages, $viewer, $profile, $section, $company, $survey, preview: true);
        } catch (HttpExceptionInterface) {
            $payload['unavailable'] = 'O cliente não tem acesso a esta seção com o plano atual da empresa.';
        }

        return $payload;
    }

    /**
     * Endereços da prévia por seção, com empresa e campanha em foco (null sem campanha).
     *
     * @return array<string, string>|null
     */
    private function previewLinks(?Company $company, ?Survey $survey): ?array
    {
        if ($company === null || $survey === null) {
            return null;
        }

        $links = [];
        foreach (Nr1ShellPreview::sections() as $key) {
            $links[$key] = route('nr1.preview', ['section' => $key, 'empresa' => $company->id, 'campanha' => $survey->id], absolute: false);
        }

        return $links;
    }

    /**
     * Conteúdo da seção (o mesmo para a tela e para a prévia).
     *
     * @return array<string, mixed>
     */
    private function sectionPayload(Request $request, Nr1ShellPageData $pages, User $user, string $profile, string $section, ?Company $company, ?Survey $survey, bool $preview = false): array
    {
        return [
            'key' => $section,
            'label' => Nr1Shell::SECTIONS[$section][0],
            'kpis' => $survey && $this->readsResults($section) && ! Nr1ShellLegacy::isLegacy($survey) ? $this->kpis($survey, $profile) : [],
            'links' => $this->links($profile, $section, $company, $survey),
        ] + $this->pageProps($request, $pages, $user, $profile, $section, $company, $survey, $preview);
    }

    /**
     * Dados das telas já fiéis ao HTML (Visão geral e Campanha NR-1). As demais seções seguem com o resumo da Etapa A.
     *
     * @return array<string, mixed>
     */
    private function pageProps(Request $request, Nr1ShellPageData $pages, User $user, string $profile, string $section, ?Company $company, ?Survey $survey, bool $preview = false): array
    {
        $stageD = app(Nr1ShellStageD::class);
        // Oportunidades é global (fila comercial): não depende da campanha em foco nem do modelo dela.
        if ($section === 'oportunidades') {
            return ['opportunities' => $stageD->opportunities($request)];
        }
        // Trilha do painel gerencial: cada leitura de resultados pela empresa fica registrada (a prévia da Talents não).
        if (! $preview && $survey !== null && $profile === Nr1Shell::PROFILE_EMPRESA && $this->readsResults($section)) {
            PsychosocialAccessLog::query()->create([
                'user_id' => $user->id,
                'company_id' => $survey->company_id,
                'survey_id' => $survey->id,
                'resource' => 'dashboard',
                'document_version_id' => null,
                'ip' => $request->ip(),
            ]);
        }

        // Campanha do modelo anterior: o legado integrado (mesmas regras do Laudo). O Plano de ação leva também o bloco
        // «Serviços que a empresa pode contratar» (as regras das dimensões valem no legado: a seção do questionário entra
        // na regra equivalente); a Visão geral, no fim, o título «Soluções Talents» com os três serviços (só Talents).
        if ($survey !== null && Nr1ShellLegacy::isLegacy($survey)) {
            $legacy = ['legacy' => app(Nr1ShellLegacy::class)->section($request, $user, $profile, $section, $survey, $company)];

            return match ($section) {
                'plano-de-acao' => $legacy + ['solutions' => $this->solutionsBlock($user, $profile, fn () => $stageD->solutionsForLegacy($profile, $survey, $user))],
                'visao-geral' => $legacy + ['solutions' => $this->solutionCards($user, $profile)],
                default => $legacy,
            };
        }

        if ($survey === null || ! in_array($section, ['visao-geral', 'campanha', 'resultados', 'plano-de-acao', 'parecer'], true)) {
            return [];
        }

        $respondents = SurveyResponse::query()->where('survey_id', $survey->id)->whereNotNull('completed_at')->count();
        $hide = $this->sampleHidden($survey, $respondents, $profile);

        return match ($section) {
            'visao-geral' => [
                'overview' => $pages->overview($survey, $hide, $this->insufficientMessage($survey)),
                'solutions' => $this->solutionCards($user, $profile),
            ],
            'campanha' => ['campaign' => $pages->campaign($survey, $user, $profile === Nr1Shell::PROFILE_TALENTS, $hide)],
            'resultados' => ['results' => $pages->results($request, $survey, $hide, $this->insufficientMessage($survey), $company, $profile === Nr1Shell::PROFILE_TALENTS)],
            'plano-de-acao' => [
                'plan' => $pages->plan($survey, $user, $profile === Nr1Shell::PROFILE_TALENTS),
                'solutions' => $this->solutionsBlock($user, $profile, fn () => $stageD->solutions($request, $profile, $survey)),
            ],
            'parecer' => ['documents' => $stageD->documents($request, $user, $profile, $survey, $company)],
        };
    }

    /**
     * Bloco «Serviços que a empresa pode contratar» do Plano de ação (catálogo, recomendações e pedidos). Mesmas permissões de antes (Nr1Shell::canSeeSolutions) e
     * as mesmas regras de conteúdo (a empresa só recebe regra ativa e revisada, depois da publicação). Para a empresa,
     * sem nada a mostrar, o bloco não vem (sem estado vazio).
     *
     * @param  callable(): array<string, mixed>  $build
     * @return array<string, mixed>|null
     */
    private function solutionsBlock(User $user, string $profile, callable $build): ?array
    {
        if (! Nr1Shell::canSeeSolutions($user, $profile)) {
            return null;
        }

        $solutions = $build();

        if (($solutions['mode'] ?? null) === 'company'
            && ($solutions['recommendations'] ?? []) === []
            && ($solutions['serviceSuggestions']['items'] ?? []) === []
            && ($solutions['requests'] ?? []) === []) {
            return null;
        }

        return $solutions + ['anchor' => Nr1Shell::SERVICES_ANCHOR];
    }

    /**
     * «Soluções Talents» no fim da Visão geral: o título e os três serviços numerados. Só a Talents com a permissão das
     * Soluções (Nr1Shell::canSeeSolutions): a empresa nunca viu esses cartões; o que ela recebe fica no Plano de ação.
     *
     * @return array<string, mixed>|null
     */
    private function solutionCards(User $user, string $profile): ?array
    {
        if ($profile !== Nr1Shell::PROFILE_TALENTS || ! Nr1Shell::canSeeSolutions($user, $profile)) {
            return null;
        }

        return ['cards' => Nr1ServiceCards::all(), 'anchor' => Nr1Shell::SOLUTIONS_ANCHOR];
    }

    /** Colaborador: entra pelo link da campanha (sem login) e vê só Campanha NR-1 e Minha jornada. */
    public function jornada(Request $request, string $token, Nr1ShellPageData $pages, string $section = 'minha-jornada'): Response
    {
        // Mesma regra de abertura da rota antiga survey.public (SurveyPublicEntry): token inexistente = 404; campanha
        // inativa, não iniciada ou encerrada = a mesma tela «Closed», sem expor título nem empresa.
        $entry = SurveyPublicEntry::resolve($token);
        abort_if($entry === null, 404);

        $survey = $entry['survey'];
        abort_unless((int) $survey->method_version_id === (int) SurveyMethodVersion::idForCode(SurveyMethodVersion::CODE_TALENTS39_V1), 404);

        $closedReason = SurveyPublicEntry::closureReason($survey, $entry['link']);
        if ($closedReason !== null) {
            return Inertia::render('Survey/Closed', [
                'message' => match ($closedReason) {
                    'inactive' => 'Esta pesquisa não está ativa no momento.',
                    'not_started' => 'Esta pesquisa ainda não iniciou.',
                    'ended' => 'Esta pesquisa já foi encerrada.',
                    default => 'Esta pesquisa não está ativa no momento.',
                },
            ]);
        }

        $menu = [];
        foreach (Nr1Shell::MATRIX[Nr1Shell::PROFILE_COLABORADOR] as $key) {
            $menu[] = ['key' => $key, 'label' => Nr1Shell::SECTIONS[$key][0], 'icon' => Nr1Shell::SECTIONS[$key][1], 'href' => route('nr1.jornada', [$token, $key])];
        }

        return Inertia::render('Nr1/Section', [
            'shell' => [
                'profile' => Nr1Shell::PROFILE_COLABORADOR,
                'profileLabel' => self::PROFILE_LABELS[Nr1Shell::PROFILE_COLABORADOR],
                'menu' => $menu,
                'current' => $section,
                'backUrl' => null,
            ],
            'context' => [
                'company' => null,
                'survey' => ['id' => $survey->id, 'title' => $survey->title, 'year' => ($survey->starts_at ?? $survey->created_at)?->year, 'respondents' => null, 'statusLabel' => null, 'published' => true],
                'companies' => [],
                'surveys' => [],
                'canPickCompany' => false,
                'awaitingPublication' => false,
                'collaborator' => true,
            ],
            'section' => [
                'key' => $section,
                'label' => Nr1Shell::SECTIONS[$section][0],
                'kpis' => [],
                'links' => [['label' => 'Responder o questionário', 'href' => route('survey.public', $token)]],
                'journey' => $pages->journey($survey, $entry['link'], $token),
            ],
        ]);
    }

    private function readsResults(string $section): bool
    {
        return in_array($section, ['visao-geral', 'resultados'], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function contextPayload(Nr1ShellContext $context, string $profile): array
    {
        $survey = $context->survey;
        $respondents = $survey
            ? SurveyResponse::query()->where('survey_id', $survey->id)->whereNotNull('completed_at')->count()
            : null;
        $insufficient = $survey !== null && $this->sampleHidden($survey, (int) $respondents, $profile);

        return [
            'company' => $context->company ? ['id' => $context->company->id, 'name' => $context->company->name] + (
                // Selo «PASSEG» e cor do avatar do cabeçalho: só no admin da Talents, pela marcação da empresa.
                PassegMark::visibleTo(auth()->user()) ? ['passeg' => (bool) $context->company->is_passeg_client] : []
            ) : null,
            'survey' => $survey ? [
                'id' => $survey->id,
                'title' => $survey->title,
                'year' => ($survey->starts_at ?? $survey->created_at)?->year,
                'respondents' => $insufficient ? null : $respondents,
                'insufficientSample' => $insufficient,
                'insufficientMessage' => $insufficient ? $this->insufficientMessage($survey) : null,
                'published' => SurveyPublicationGate::allows($survey),
                'statusLabel' => $this->statusLabel($survey),
                'statusBadge' => $this->statusBadge($survey),
            ] : null,
            'companies' => $context->companies->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'surveys' => $context->surveys->map(fn (Survey $s) => ['id' => $s->id, 'title' => $s->title, 'year' => ($s->starts_at ?? $s->created_at)?->year, 'legacy' => Nr1ShellLegacy::isLegacy($s)])->values()->all(),
            'canPickCompany' => $context->canPickCompany,
            'awaitingPublication' => $context->awaitingPublication,
            'collaborator' => false,
        ];
    }

    /**
     * Href do item do menu com empresa/campanha na query, para a troca de seção não depender só da sessão.
     */
    private function sectionHref(string $section, Nr1ShellContext $context): string
    {
        $query = array_filter([
            'empresa' => $context->company?->id,
            'campanha' => $context->survey?->id,
        ], fn ($value) => $value !== null);

        return route('nr1.'.$section, $query, absolute: false);
    }

    /**
     * Empresa (e colaborador) não veem número nem percentual de participação abaixo do grupo mínimo da campanha;
     * Talents mantém o comportamento das telas antigas.
     */
    private function sampleHidden(Survey $survey, int $respondents, string $profile): bool
    {
        return $profile !== Nr1Shell::PROFILE_TALENTS && $respondents < Nr1GroupPrivacy::minFor($survey);
    }

    private function insufficientMessage(Survey $survey): string
    {
        return 'Amostra insuficiente: com menos de '.Nr1GroupPrivacy::minFor($survey).' respostas, o número e a participação não são exibidos.';
    }

    /**
     * Estado do cabeçalho com tom: Publicado (verde), Em revisão (âmbar), Em edição (cinza). Campanha sem publicação:
     * Ativa (verde) ou Encerrada (cinza). Regra única em Nr1ShellCampaignStatus (também na escolha de empresa).
     *
     * @return array{label: string, tone: 'ok'|'warn'|'gray'}
     */
    private function statusBadge(Survey $survey): array
    {
        $v11 = $survey->usesReviewFlow();
        $round = $v11 && $survey->requires_publication && $survey->published_at === null ? app(ReviewRoundService::class)->currentRound($survey) : null;

        return Nr1ShellCampaignStatus::badge($survey, $v11, $round?->status);
    }

    private function statusLabel(Survey $survey): string
    {
        if (! $survey->requires_publication) {
            return $survey->status === 'closed' ? 'Campanha encerrada' : 'Campanha ativa';
        }

        return $survey->published_at !== null ? 'Publicado' : 'Aguardando publicação';
    }

    /**
     * Números reais do painel; a empresa só chega aqui com a campanha já publicada.
     *
     * @return list<array{label: string, value: string, hint: string|null}>
     */
    private function kpis(Survey $survey, string $profile): array
    {
        $cards = app(PsychosocialDashboardBuilder::class)->build($survey)['cards'] ?? [];
        if (($cards['overall'] ?? null) === null) {
            return [];
        }

        $hidden = $this->sampleHidden($survey, (int) ($cards['participation']['respondents'] ?? 0), $profile);
        $participation = $hidden
            ? ['label' => 'Participação', 'value' => '—', 'hint' => $this->insufficientMessage($survey)]
            : ['label' => 'Participação', 'value' => (string) $cards['participation']['percent_label'], 'hint' => $cards['participation']['respondents'].' respostas · '.($cards['participation']['eligible'] ?? '—').' elegíveis'];

        return [
            ['label' => 'Índice geral da pesquisa', 'value' => $cards['overall']['score_label'].' / 5', 'hint' => $cards['overall']['band_label']],
            $participation,
            ['label' => 'Dimensões em atenção', 'value' => $cards['attention']['count'].' / '.$cards['attention']['total'], 'hint' => null],
            ['label' => 'Plano de ação', 'value' => $cards['plan']['confirmed'].' / '.$cards['plan']['total'], 'hint' => 'Medidas com responsável confirmado'],
        ];
    }

    /**
     * Telas de apoio de cada seção: o shell encaixa o contexto e leva até elas.
     *
     * @return list<array{label: string, href: string}>
     */
    private function links(string $profile, string $section, ?Company $company, ?Survey $survey): array
    {
        $links = [];

        if ($profile === Nr1Shell::PROFILE_TALENTS && $company && $survey) {
            $args = [$company->id, $survey->id];
            $links = match ($section) {
                'visao-geral', 'resultados' => [['Abrir resultados (com Revisão interna)', route('admin.companies.surveys.results.show', $args)]],
                'campanha' => [['Abrir a campanha NR-1', route('admin.companies.surveys.campaign.show', $args)]],
                'plano-de-acao' => [['Abrir o plano de ação', route('admin.companies.surveys.measures.edit', $args)]],
                default => [],
            };
        }

        if ($profile === Nr1Shell::PROFILE_EMPRESA && $survey) {
            $links = match ($section) {
                'campanha' => [['Abrir a campanha', route('client.surveys.show', $survey)]],
                default => [],
            };
        }

        if (in_array($profile, [Nr1Shell::PROFILE_TALENTS, Nr1Shell::PROFILE_COMERCIAL], true)) {
            $links = array_merge($links, match ($section) {
                'oportunidades' => [['Abrir a fila de oportunidades', route('admin.nr1-opportunities.index')]],
                default => [],
            });
        }

        return array_map(fn (array $link) => ['label' => $link[0], 'href' => $link[1]], $links);
    }
}
