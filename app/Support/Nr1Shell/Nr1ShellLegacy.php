<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Admin\ActionPlanAdminController;
use App\Http\Controllers\Client\ActionPlanController;
use App\Http\Controllers\Client\SurveyResultsController;
use App\Models\ActionPlan;
use App\Models\ActionPlanItem;
use App\Models\Company;
use App\Models\PsychosocialDocumentVersion;
use App\Models\PsychosocialMeasure;
use App\Models\Survey;
use App\Models\SurveyCampaignRegistration;
use App\Models\User;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\PsychosocialDashboardBuilder;
use App\Services\SurveyResultsPresenter;
use App\Support\Nr1GroupPrivacy;
use App\Support\Nr1InstrumentMatrix;
use App\Support\Nr1RiskScenarioResolver;
use App\Support\SurveyPublicationGate;
use Illuminate\Http\Request;

/**
 * Campanhas do modelo anterior (sem fluxo de revisão) dentro do shell NR-1, única tela delas: as regras de acesso,
 * publicação, MFA e o fluxo Diagnóstico/Parecer/Publicar são os do Laudo. Nada aqui grava dado; as ações do laudo postam
 * para as rotas de ação.
 */
final class Nr1ShellLegacy
{
    public const NOTICE = 'Pesquisa no modelo anterior';

    public static function isLegacy(Survey $survey): bool
    {
        return ! $survey->usesReviewFlow();
    }

    /**
     * Dados da seção legada. Retorna null quando a seção não existe no modelo anterior (só aviso).
     *
     * @return array<string, mixed>
     */
    public function section(Request $request, User $user, string $profile, string $section, Survey $survey, ?Company $company): array
    {
        $forTalents = $profile === Nr1Shell::PROFILE_TALENTS;
        $base = [
            'notice' => self::NOTICE,
            'minPerSector' => (int) $survey->min_responses_for_breakdown,
            'forTalents' => $forTalents,
        ];

        // A empresa precisa dos mesmos módulos das rotas antigas (Resultados: pesquisas; Plano: planos_acao; Parecer,
        // com o Inventário publicado: relatorios — o plano dentro do parecer continua pedindo planos_acao).
        if (! $forTalents) {
            $module = match ($section) {
                'plano-de-acao' => PermissionModule::PlanosAcao,
                'parecer' => PermissionModule::Relatorios,
                default => PermissionModule::Pesquisas,
            };
            abort_unless($user->canAccess($module, PermissionAction::View), 403);
        }

        return $base + match ($section) {
            'visao-geral' => ['overview' => $this->overview($survey, $forTalents)],
            'campanha' => ['campaign' => $this->campaign($survey, $forTalents)],
            'resultados' => ['results' => $this->results($request, $survey, $company, $forTalents)],
            'plano-de-acao' => ['plan' => $this->plan($survey, $company, $user, $forTalents)],
            'parecer' => [
                'documents' => $this->documents($request, $user, $survey, $company, $forTalents),
                'inventory' => $this->inventory($survey, $company, $forTalents),
            ],
            default => [],
        };
    }

    /**
     * Cabeçalho do laudo (período, cenário de risco, mínimo por setor, última publicação) + indicador geral e dimensões.
     *
     * @return array<string, mixed>
     */
    private function overview(Survey $survey, bool $forTalents): array
    {
        $presented = SurveyResultsPresenter::forSurvey($survey);
        $overall = $presented['overall'];
        $bandLabels = $presented['bandLabels'];
        $plan = ActionPlan::query()->where('survey_id', $survey->id)->where('company_id', $survey->company_id)->first();
        $published = $plan?->admin_published_at !== null;

        $respondents = $overall !== null ? (int) $overall->respondent_count : 0;
        $minGroup = Nr1GroupPrivacy::minFor($survey);
        // Empresa: abaixo do grupo mínimo, sem número nem percentual de participação (mesma regra da V11).
        $hideParticipation = ! $forTalents && $respondents < $minGroup;
        $eligible = self::eligible($survey, $respondents);
        $sections = collect($presented['bySection']);
        $items = $plan?->items()->get() ?? collect();
        $measures = PsychosocialMeasure::query()->where('survey_id', $survey->id)->get();
        // A empresa só vê o plano depois da publicação do parecer (gate do legado).
        $planVisible = $forTalents || $published;
        if ($measures->isNotEmpty()) {
            $planCount = $measures->count();
            $planConfirmed = $measures->filter(fn (PsychosocialMeasure $measure) => $measure->hasConfirmedResponsible())->count();
        } else {
            $planCount = $items->count();
            $planConfirmed = $items->filter(fn ($item) => filled($item->responsible_name))->count();
        }

        $cards = $overall === null ? null : [
            'overall' => [
                'score_label' => number_format((float) $overall->average_score, 2, ',', ''),
                'risk_level' => (string) $overall->risk_level,
                'band_label' => $bandLabels[$overall->risk_level] ?? (string) $overall->risk_level,
                'band_labels' => $bandLabels,
            ],
            'participation' => $hideParticipation
                ? ['hidden' => true, 'message' => self::insufficient($minGroup)]
                : [
                    'hidden' => false,
                    'respondents' => $respondents,
                    'eligible' => $eligible,
                    'percent_label' => $eligible ? number_format($respondents / $eligible * 100, 1, ',', '.').'%' : null,
                ],
            'attention' => [
                'count' => $sections->filter(fn ($row) => in_array($row->risk_level, ['yellow', 'red'], true))->count(),
                'total' => $sections->count(),
            ],
            // Com medidas geradas, o cartão conta responsável confirmado nelas. Sem medidas, usa os itens antigos do parecer.
            'plan' => $planVisible && $planCount > 0 ? [
                'confirmed' => $planConfirmed,
                'total' => $planCount,
            ] : null,
            'planMessage' => match (true) {
                ! $planVisible => 'O plano aparece quando a Talents publicar o parecer.',
                $planCount === 0 => 'Plano de ação ainda não elaborado no parecer.',
                default => null,
            },
        ];

        $strengthsPayload = $this->strengthsFromSurvey($survey, $respondents, $minGroup, $hideParticipation);
        $matrix = Nr1InstrumentMatrix::forTemplate((int) $survey->survey_template_id);

        return [
            'cards' => $cards,
            'instrument' => [
                'questions' => count($matrix),
                'dimensions' => collect($matrix)->pluck('section_id')->unique()->count(),
            ],
            'strengths' => $strengthsPayload['strengths'],
            'strengthsEmpty' => $strengthsPayload['strengthsEmpty'],
            'strengthsBase' => $strengthsPayload['strengthsBase'],
            'title' => $survey->title,
            'period' => ($survey->starts_at?->format('d/m/Y') ?? '—').' — '.($survey->ends_at?->format('d/m/Y') ?? '—'),
            'surveyStatus' => $survey->status,
            'riskScenario' => $overall !== null
                ? (Nr1RiskScenarioResolver::scenarioConfig(Nr1RiskScenarioResolver::forSurvey($survey) ?? 'green')['short_label'] ?? null)
                : null,
            'minPerSector' => (int) $survey->min_responses_for_breakdown,
            'lastPublication' => $plan?->admin_published_at?->format('d/m/Y H:i'),
            'publicationLabel' => $published ? 'Publicado para a empresa' : ($forTalents ? 'Rascunho — ainda não enviado' : 'Aguardando publicação'),
            'published' => $published,
            'respondents' => $overall !== null ? (int) $overall->respondent_count : 0,
            'overall' => $overall !== null ? ['score_label' => number_format((float) $overall->average_score, 2, ',', ''), 'risk_level' => $overall->risk_level] : null,
            'dimensions' => collect($presented['bySection'])->map(fn ($row) => [
                'title' => $row->meta['section_title'] ?? $row->section?->title ?? '—',
                'score_label' => number_format((float) $row->average_score, 2, ',', ''),
                'risk_level' => $row->risk_level,
                'band_label' => $bandLabels[$row->risk_level] ?? (string) $row->risk_level,
                'bar_percent' => round(((float) $row->average_score - 1) / 4 * 100, 1),
            ])->values()->all(),
        ];
    }

    /**
     * Pontos fortes da pesquisa efetuada (qualquer modelo): as perguntas com maior % de respostas favoráveis,
     * com a mesma polaridade e o mesmo piso de anonimato da V11.
     *
     * @return array{strengths: list<array<string, mixed>>, strengthsEmpty: ?string, strengthsBase: ?int}
     */
    private function strengthsFromSurvey(
        Survey $survey,
        int $respondents,
        int $minGroup,
        bool $hideParticipation,
    ): array {
        if ($respondents === 0) {
            return [
                'strengths' => [],
                'strengthsEmpty' => 'Ainda não há respostas para destacar pontos fortes.',
                'strengthsBase' => null,
            ];
        }

        if ($hideParticipation || $respondents < $minGroup) {
            return [
                'strengths' => [],
                'strengthsEmpty' => "Pontos fortes aparecem quando a campanha tiver ao menos {$minGroup} respostas, para proteger o anonimato.",
                'strengthsBase' => null,
            ];
        }

        $dashboard = app(PsychosocialDashboardBuilder::class)->build($survey);
        $rows = collect($dashboard['strengths'] ?? [])->take(3)->values();
        if ($rows->isEmpty()) {
            return [
                'strengths' => [],
                'strengthsEmpty' => 'Ainda não há respostas para destacar pontos fortes.',
                'strengthsBase' => null,
            ];
        }

        return [
            'strengths' => $rows->map(fn (array $row) => [
                'item' => (int) ($row['position'] ?? 0),
                'dimension' => $row['section_title'] ?? null,
                'body' => (string) ($row['body'] ?? ''),
                'pct_label' => (string) ($row['favorable_pct_label'] ?? ''),
                'favorable' => (int) ($row['favorable'] ?? 0),
                'n' => (int) ($row['n'] ?? 0),
            ])->values()->all(),
            'strengthsEmpty' => null,
            'strengthsBase' => (int) ($rows->max('n') ?? $respondents),
        ];
    }

    /**
     * Campanha NR-1 no modelo anterior: só o que existe (período, coleta, participação e link público).
     *
     * @return array<string, mixed>
     */
    private function campaign(Survey $survey, bool $forTalents): array
    {
        $reason = $survey->publicParticipationClosureReason();
        $completed = $survey->completedResponses()->count();
        $minGroup = Nr1GroupPrivacy::minFor($survey);
        $hide = ! $forTalents && $completed < $minGroup;
        $eligible = self::eligible($survey, $completed);
        $survey->loadMissing('template.sections.questions');
        $publicUrl = $reason === null ? route('survey.public', ['token' => $survey->public_token]) : null;

        return [
            'facts' => Nr1ShellCampaignFacts::build($survey),
            'questionnaire' => [
                'questions' => (int) ($survey->template?->sections->sum(fn ($section) => $section->questions->count()) ?? 0),
                'dimensions' => (int) ($survey->template?->sections->count() ?? 0),
            ],
            'participation' => $hide ? null : [
                'completed' => $completed,
                'eligible' => $eligible,
                'percent' => $eligible ? round($completed / $eligible * 100, 1) : null,
                'percent_label' => $eligible ? number_format($completed / $eligible * 100, 1, ',', '.').'%' : null,
            ],
            'insufficientMessage' => $hide ? self::insufficient($minGroup) : null,
            'publicQr' => $publicUrl !== null ? Nr1ShellCampaignFacts::qr($publicUrl) : null,
            'registrationUrl' => $forTalents ? route('admin.companies.surveys.registration.edit', [$survey->company_id, $survey->id]) : null,
            'period' => ($survey->starts_at?->format('d/m/Y') ?? '—').' — '.($survey->ends_at?->format('d/m/Y') ?? '—'),
            'open' => $reason === null,
            'label' => match ($reason) {
                null => 'Campanha aberta',
                'not_started' => 'Campanha ainda não iniciada',
                'ended' => 'Campanha encerrada',
                default => 'Campanha inativa',
            },
            'completed' => $hide ? null : $completed,
            'publicUrl' => $publicUrl,
        ];
    }

    /**
     * Laudo 01 Diagnóstico: as mesmas props do painel de resultados (Talents: do laudo; empresa: de Resultados).
     *
     * @return array<string, mixed>
     */
    private function results(Request $request, Survey $survey, ?Company $company, bool $forTalents): array
    {
        $props = $forTalents && $company !== null
            ? app(ActionPlanAdminController::class)->laudoProps($company, $survey)
            : app(SurveyResultsController::class)->resultsProps($request, $survey);

        $panel = array_intersect_key($props, array_flip([
            'survey', 'bandLabels', 'overall', 'bySection', 'deptOveralls', 'deptSectionsByDepartment', 'insights',
            'questionDistributions', 'departmentParticipation', 'questionDistributionsByDepartment', 'polarityPending',
        ]));

        return [
            'panel' => $panel,
            // Empresa: a Mia vem no corpo de Resultados; Talents usa o cartão do painel.
            'ai' => $forTalents ? Nr1ShellAi::payload($survey, true, $request->user()) : null,
            'client' => $forTalents ? null : array_intersect_key($props, array_flip(['aiEnabled', 'aiAnalysis', 'aiAnalysisPending', 'riskScenarioLabel', 'actionPlanPublished'])),
            'recalculateUrl' => match (true) {
                $forTalents => route('admin.companies.surveys.recalculate', [$survey->company_id, $survey->id]),
                SurveyPublicationGate::isPublished($survey) => null,
                default => route('client.surveys.recalculate', $survey->id),
            },
            'reports' => $forTalents ? [] : $this->clientReports($survey, (bool) ($props['actionPlanPublished'] ?? false)),
            'nextUrl' => route('nr1.parecer'),
        ];
    }

    /**
     * Plano de ação no modelo anterior. As medidas geradas (psychosocial_measures) aparecem em «Da análise à execução»
     * para a Talents e, depois da publicação do parecer, para a empresa. Os itens antigos do laudo seguem no payload.
     *
     * @return array<string, mixed>
     */
    private function plan(Survey $survey, ?Company $company, User $user, bool $forTalents): array
    {
        $plan = ActionPlan::query()->where('survey_id', $survey->id)->where('company_id', $survey->company_id)->first();
        $published = $plan?->admin_published_at !== null;
        if (! $forTalents && ! $published) {
            return ['locked' => true, 'published' => false, 'items' => [], 'action' => null];
        }

        $staff = $forTalents && $company !== null;

        return [
            'locked' => false,
            'published' => $published,
            'publishedAt' => $plan?->admin_published_at?->format('d/m/Y H:i'),
            'items' => ($plan?->items()->get() ?? collect())->map(fn (ActionPlanItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'responsible' => $item->responsible_name,
                'due' => $item->due_date?->format('d/m/Y'),
                'status' => (string) $item->status,
            ])->values()->all(),
            'action' => PsychosocialMeasure::query()->where('survey_id', $survey->id)->exists()
                ? app(Nr1ShellPageData::class)->plan($survey, $user, $forTalents)
                : null,
            'editUrl' => $staff ? route('nr1.parecer') : null,
            'pdfUrl' => match (true) {
                $staff => route('admin.companies.surveys.action-plan.pdf', [$company->id, $survey->id]),
                $published => route('client.surveys.reports.action-plan', $survey->id),
                default => null,
            },
        ];
    }

    /**
     * Último bloco do «Parecer» no modelo anterior (antes na seção Documentos): o Inventário de Riscos Psicossocial com
     * o arquivo que existe hoje e, só para a Talents, o histórico REAL (publicação do parecer e versões liberadas). A
     * empresa só recebe o link depois da publicação do parecer. Fluxo: liberar → publicar, sem validação nem PASSEG.
     *
     * @return array{title: string, text: string, url: ?string, pending: string, history: ?list<array{at: ?string, label: string}>}
     */
    private function inventory(Survey $survey, ?Company $company, bool $forTalents): array
    {
        $plan = ActionPlan::query()->where('survey_id', $survey->id)->where('company_id', $survey->company_id)->first();
        $published = $plan?->admin_published_at !== null;
        $staff = $forTalents && $company !== null;

        $block = [
            'title' => 'Inventário de Riscos Psicossocial',
            'text' => 'Parecer técnico com metodologia, resultados, prioridades e o plano de ação com responsáveis e prazos.',
            'url' => match (true) {
                $staff => route('admin.companies.surveys.action-plan.document-pdf', [$company->id, $survey->id]),
                $published => route('client.surveys.reports.action-plan', $survey->id),
                default => null,
            },
            'pending' => 'Disponível quando a Talents publicar o parecer.',
            'history' => null,
        ];

        if (! $staff) {
            return $block;
        }

        $history = collect();
        if ($plan?->admin_published_at !== null) {
            $history->push(['at' => $plan->admin_published_at, 'label' => 'Parecer e plano publicados para a empresa']);
        }
        // Versões liberadas dos documentos do Laudo (nunca há rascunho nesta tabela). Versões validadas e dossiês
        // antigos ficam no banco como histórico, fora da tela: não há mais etapa de validação nem dossiê.
        PsychosocialDocumentVersion::query()
            ->where('kind', PsychosocialDocumentVersion::KIND_RELEASED)
            ->whereHas('document', fn ($query) => $query->where('survey_id', $survey->id)
                ->whereIn('type', PsychosocialDocumentService::supportedTypes()))
            ->with('document')
            ->get()
            ->each(function (PsychosocialDocumentVersion $version) use ($history): void {
                $label = PsychosocialDocumentService::label($version->document->type);
                $history->push([
                    'at' => $version->created_at,
                    'label' => "{$label}: versão {$version->version_number} liberada",
                ]);
            });

        return array_merge($block, [
            'history' => $history->sortByDesc('at')->map(fn (array $row) => [
                'at' => $row['at']?->format('d/m/Y H:i'),
                'label' => $row['label'],
            ])->values()->all(),
        ]);
    }

    /** Exportações agregadas e impressão do painel (mesmas rotas e mesmo registro de acesso). */
    public static function panelExports(Survey $survey): array
    {
        return [
            ['label' => 'Imprimir panorama', 'href' => route('client.surveys.psychosocial-dashboard.print', $survey->id)],
            ['label' => 'Exportar perguntas (CSV)', 'href' => route('client.surveys.psychosocial-dashboard.export.items', $survey->id)],
            ['label' => 'Exportar CSV agregado', 'href' => route('client.surveys.psychosocial-dashboard.export.csv', $survey->id)],
            ['label' => 'Exportar JSON agregado', 'href' => route('client.surveys.psychosocial-dashboard.export.json', $survey->id)],
        ];
    }

    /** Elegíveis do cadastro técnico (nunca estimados); ignorados se forem menores que as respostas. */
    private static function eligible(Survey $survey, int $respondents): ?int
    {
        $eligible = SurveyCampaignRegistration::query()->where('survey_id', $survey->id)->value('eligible_count');

        return $eligible !== null && (int) $eligible > 0 && (int) $eligible >= $respondents ? (int) $eligible : null;
    }

    private static function insufficient(int $minGroup): string
    {
        return 'Amostra insuficiente: com menos de '.$minGroup.' respostas, o número e a participação não são exibidos.';
    }

    /**
     * Laudo 02 Parecer + 03 Publicar + Documentos liberados (Talents) ou o parecer e plano publicados (empresa).
     *
     * @return array<string, mixed>
     */
    private function documents(Request $request, User $user, Survey $survey, ?Company $company, bool $forTalents): array
    {
        if ($forTalents && $company !== null) {
            return ['laudo' => app(ActionPlanAdminController::class)->laudoProps($company, $survey)];
        }

        // O parecer e o plano publicados seguem a regra de antes (planos_acao); sem ela, a empresa vê só o Inventário.
        if (! $user->canAccess(PermissionModule::PlanosAcao, PermissionAction::View)) {
            return ['actionPlan' => null, 'reports' => []];
        }

        $plan = app(ActionPlanController::class)->opinionProps($request, $survey);
        $published = ! ($plan['actionPlanLocked'] ?? true);

        return ['actionPlan' => $plan, 'reports' => $this->clientReports($survey, $published)];
    }

    /**
     * Relatórios automáticos e exportações da empresa no modelo anterior.
     *
     * @return list<array{label: string, href: string}>
     */
    private function clientReports(Survey $survey, bool $planPublished): array
    {
        $reports = [];
        if ($planPublished) {
            $reports[] = ['label' => 'Plano de ação (PDF)', 'href' => route('client.surveys.reports.action-plan', $survey->id)];
        }

        return array_merge($reports, [
            ['label' => 'Encaminhamento técnico', 'href' => route('client.surveys.reports.referral', $survey->id)],
            ['label' => 'Dados técnicos (RH)', 'href' => route('client.surveys.reports.technical', $survey->id)],
            ['label' => 'Exportar JSON (agregado)', 'href' => route('client.surveys.export.json', $survey->id)],
            ['label' => 'Exportar CSV (agregado)', 'href' => route('client.surveys.export.csv', $survey->id)],
        ], self::panelExports($survey));
    }
}
