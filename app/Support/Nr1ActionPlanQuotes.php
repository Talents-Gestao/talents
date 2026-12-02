<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\CompanyContact;
use App\Models\Nr1Opportunity;
use App\Models\PsychosocialMeasure;
use App\Models\Survey;
use App\Models\SurveyResult;
use App\Models\User;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * «Orçamentos solicitados» (só Talents): os pedidos de orçamento do plano de ação, do mais recente ao mais antigo.
 * Uma fonte para as duas telas que abrem o mesmo modal (`ActionPlanQuotesDialog`): o Plano de ação do NR-1 (só a
 * campanha em foco) e Leads (todas as empresas, com os detalhes do pedido e o pré-preenchimento do «Abrir lead»).
 * A situação muda pela mesma rota (`admin.companies.surveys.action-plan-quotes.status`, `companies:edit`).
 */
class Nr1ActionPlanQuotes
{
    /** Quem vê a lista: Talents com acesso a Empresas. Quem muda a situação: Talents com edição de Empresas. */
    public static function canView(?User $user): bool
    {
        return $user !== null && $user->isSuperAdmin() && $user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View);
    }

    /**
     * Pedidos de uma campanha (Plano de ação do NR-1).
     *
     * @return array{rows: list<array<string, mixed>>, open_count: int, statuses: array<string, string>, canEdit: bool}
     */
    public function forSurvey(Survey $survey, User $user): array
    {
        return $this->payload(
            Nr1Opportunity::query()->where('survey_id', $survey->id)->where('company_id', $survey->company_id),
            $user,
            withDetails: false,
        );
    }

    /**
     * Pedidos de todas as empresas (Leads), com os detalhes de cada pedido.
     *
     * @return array{rows: list<array<string, mixed>>, open_count: int, statuses: array<string, string>, canEdit: bool}
     */
    public function forAll(User $user): array
    {
        return $this->payload(Nr1Opportunity::query(), $user, withDetails: true);
    }

    /**
     * @param  Builder<Nr1Opportunity>  $query
     * @return array{rows: list<array<string, mixed>>, open_count: int, statuses: array<string, string>, canEdit: bool}
     */
    private function payload(Builder $query, User $user, bool $withDetails): array
    {
        $canEdit = $user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::Edit);

        $quotes = $query
            ->where('origin', Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE)
            ->with(['requester:id,name,email', 'survey:id,title,company_id,method_version_id', 'company:id,name,legal_name,cnpj,contact_email'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get();

        $measuresBySurvey = $withDetails ? $this->measuresBySurvey($quotes) : collect();

        $rows = $quotes->map(function (Nr1Opportunity $quote) use ($canEdit, $withDetails, $measuresBySurvey): array {
            $row = [
                'id' => $quote->id,
                'company' => $quote->company?->name,
                'survey' => $quote->survey?->title,
                'requester' => $quote->requester?->name ?? '—',
                'requested_at' => $quote->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'status' => $quote->quoteStatus(),
                'status_label' => Nr1Opportunity::QUOTE_STATUS_LABELS[$quote->quoteStatus()],
                // Ganho/Perdido é decidido na fila comercial; aqui fica só de leitura.
                'closed_label' => $quote->isOpen() ? null : Nr1Opportunity::STATUS_LABELS[$quote->status],
                'need' => $quote->need,
                'url' => $canEdit && $quote->isOpen()
                    ? route('admin.companies.surveys.action-plan-quotes.status', [$quote->company_id, $quote->survey_id, $quote->id])
                    : null,
            ];

            return $withDetails ? $row + ['details' => $this->details($quote, $measuresBySurvey->get($quote->survey_id, []))] : $row;
        })->values()->all();

        return [
            'rows' => $rows,
            'open_count' => collect($rows)->whereIn('status', [Nr1Opportunity::QUOTE_STATUS_NEW, Nr1Opportunity::QUOTE_STATUS_IN_REVIEW])->count(),
            'statuses' => Nr1Opportunity::QUOTE_STATUS_LABELS,
            'canEdit' => $canEdit,
        ];
    }

    /**
     * Detalhes do pedido e o pré-preenchimento do formulário de novo lead (nada é criado: o admin revisa e salva).
     * Telefone só quando existe (contato da empresa com o mesmo e-mail de quem pediu); nada é inventado.
     *
     * @param  list<array{factor: string, band: ?string}>  $measures
     * @return array<string, mixed>
     */
    private function details(Nr1Opportunity $quote, array $measures): array
    {
        $company = $quote->company;
        $requester = $quote->requester;
        $requesterContact = $requester?->email
            ? CompanyContact::query()->where('company_id', $quote->company_id)->where('email', $requester->email)->first(['name', 'phone'])
            : null;
        $companyContact = CompanyContact::query()->where('company_id', $quote->company_id)
            ->orderByDesc('is_primary')->orderBy('id')->first(['name', 'email', 'phone']);
        $surveyTitle = (string) ($quote->survey?->title ?? '');

        return [
            'company' => [
                'name' => $company?->name,
                'legal_name' => $company?->legal_name,
                'cnpj' => $company?->cnpj,
                'contact' => array_filter([
                    'name' => $companyContact?->name,
                    'email' => $companyContact?->email ?? $company?->contact_email,
                    'phone' => $companyContact?->phone,
                ], fn ($value) => filled($value)) ?: null,
            ],
            'requester' => [
                'name' => $requester?->name,
                'email' => $requester?->email,
                'phone' => $requesterContact?->phone,
            ],
            'survey' => [
                'title' => $surveyTitle,
                'url' => $quote->survey ? Nr1Shell::campaignUrl('plano-de-acao', $quote->survey) : null,
            ],
            'measures' => $measures,
            'lead' => [
                'name' => (string) ($requester?->name ?? ''),
                'email' => (string) ($requester?->email ?? ''),
                'phone' => (string) ($requesterContact?->phone ?? ''),
                'company' => (string) ($company?->legal_name ?: ($company?->name ?? '')),
                'message' => "Orçamento das medidas do plano de ação — campanha «{$surveyTitle}»",
            ],
        ];
    }

    /**
     * Medidas do plano de cada campanha com a faixa da dimensão (resultado geral gravado; nada recalculado aqui).
     *
     * @param  Collection<int, Nr1Opportunity>  $quotes
     * @return Collection<int, list<array{factor: string, band: ?string}>>
     */
    private function measuresBySurvey(Collection $quotes): Collection
    {
        return $quotes->pluck('survey')->filter()->unique('id')->mapWithKeys(function (Survey $survey): array {
            $method = Nr1BandLabels::methodCode($survey);
            $levels = SurveyResult::query()
                ->where('survey_id', $survey->id)->whereNull('department_id')->whereNotNull('survey_template_section_id')
                ->with('section:id,title')
                ->get(['survey_template_section_id', 'risk_level'])
                ->mapWithKeys(fn (SurveyResult $result) => [Nr1MeasureCatalog::dimensionKey((string) $result->section?->title) => $result->risk_level]);

            $measures = PsychosocialMeasure::query()->where('survey_id', $survey->id)
                ->orderBy('sort_order')->orderBy('id')->get(['factor_label'])
                ->map(function (PsychosocialMeasure $measure) use ($levels, $method): array {
                    $level = $levels->get(Nr1MeasureCatalog::dimensionKey((string) $measure->factor_label));

                    return ['factor' => (string) $measure->factor_label, 'band' => $level ? Nr1BandLabels::label($level, $method) : null];
                })->values()->all();

            return [$survey->id => $measures];
        });
    }
}
