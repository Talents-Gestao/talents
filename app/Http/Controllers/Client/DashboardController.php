<?php

namespace App\Http\Controllers\Client;

use App\Enums\HiringProcessStage;
use App\Enums\StrategicCalendarItemKind;
use App\Http\Controllers\Controller;
use App\Models\ActionPlanItem;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\HiringProcess;
use App\Models\StrategicCalendarItem;
use App\Models\Survey;
use App\Models\SurveyResult;
use App\Models\TaskCard;
use App\Support\Nr1BandLabels;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionOwnerLinks;
use App\Support\Perception\PerceptionWelcome;
use App\Support\StrategicCalendarClientEnricher;
use App\Support\StrategicCalendarOccurrenceExpander;
use App\Support\StrategicCalendarPeriod;
use App\Support\SurveyPublicationGate;
use App\Support\Tasks\PortalTaskAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;
        $userId = (int) $request->user()->id;

        $activeSurveys = Survey::query()
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->count();

        $lastSurvey = Survey::query()
            ->where('company_id', $companyId)
            ->with('template')
            ->orderByDesc('id')
            ->first();

        $overall = null;
        $completionRate = null;
        $sectionResults = [];
        // T02: resultado de campanha que exige publicação só aparece depois de "Publicado".
        $resultsVisible = $lastSurvey !== null && SurveyPublicationGate::allows($lastSurvey);

        if ($lastSurvey) {
            $overall = $resultsVisible
                ? SurveyResult::query()
                    ->where('survey_id', $lastSurvey->id)
                    ->whereNull('survey_template_section_id')
                    ->whereNull('department_id')
                    ->first()
                : null;

            $responsesTotal = $lastSurvey->responses()->count();
            $responsesDone = $lastSurvey->completedResponses()->count();
            $completionRate = $responsesTotal > 0 ? round(100 * $responsesDone / $responsesTotal, 1) : null;

            $sectionResults = ! $resultsVisible ? [] : SurveyResult::query()
                ->where('survey_id', $lastSurvey->id)
                ->whereNotNull('survey_template_section_id')
                ->whereNull('department_id')
                ->join('survey_template_sections', 'survey_template_sections.id', '=', 'survey_results.survey_template_section_id')
                ->orderByDesc('survey_results.average_score')
                ->limit(3)
                ->get([
                    'survey_template_sections.title as section_name',
                    'survey_results.average_score',
                    'survey_results.risk_level',
                ])
                ->map(fn ($row) => [
                    'section_name' => $row->section_name,
                    'average_score' => (float) $row->average_score,
                    'risk_level' => $row->risk_level,
                ])
                ->all();
        }

        $company = Company::query()->find($companyId);
        $complaintsPublicUrl = $company?->complaints_public_token
            ? url('/denuncia/'.$company->complaints_public_token)
            : null;
        $suggestionsPublicUrl = $company?->complaints_public_token
            ? url('/sugestoes/'.$company->complaints_public_token)
            : null;

        $pendingComplaintsCount = Complaint::query()
            ->where('company_id', $companyId)
            ->whereIn('status', ['new', 'under_review'])
            ->count();

        $openActionPlanCount = ActionPlanItem::query()
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereHas('actionPlan', fn ($q) => $q->where('company_id', $companyId)
                ->whereHas('survey', fn ($s) => SurveyPublicationGate::scopeVisible($s)))
            ->count();

        $openActionPlanItems = ActionPlanItem::query()
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereHas('actionPlan', fn ($q) => $q->where('company_id', $companyId)
                ->whereHas('survey', fn ($s) => SurveyPublicationGate::scopeVisible($s)))
            ->with(['actionPlan' => fn ($q) => $q->select('id', 'survey_id', 'company_id')->with('survey:id,title')])
            ->orderByRaw("CASE WHEN action_plan_items.status = 'in_progress' THEN 0 ELSE 1 END")
            ->orderBy('due_date')
            ->limit(5)
            ->get(['id', 'title', 'status', 'due_date', 'action_plan_id'])
            ->map(fn (ActionPlanItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'status' => $item->status,
                'due_date' => $item->due_date?->toDateString(),
                'survey_title' => $item->actionPlan?->survey?->title,
            ]);

        // Mesma regra da tela de Tarefas (PortalTaskAccess): inclui cartões sem empresa atribuídos ao usuário.
        $pendingTasks = PortalTaskAccess::scopeCards(TaskCard::query(), $request->user())
            ->whereNull('completed_at')
            ->whereHas('members', fn ($q) => $q->where('users.id', $userId))
            ->with(['list:id,name'])
            ->orderByRaw('due_date ASC NULLS LAST')
            ->limit(5)
            ->get(['id', 'title', 'due_date', 'list_id'])
            ->map(fn (TaskCard $card) => [
                'id' => $card->id,
                'title' => $card->title,
                'due_date' => $card->due_date?->toDateString(),
                'list_title' => $card->list?->name,
            ]);

        $upcomingCalendar = null;
        if ($company) {
            $today = Carbon::today()->startOfDay();
            $weekEnd = $today->copy()->addDays(7)->endOfDay();
            $calendarRange = StrategicCalendarPeriod::forCompany($company);
            if ($calendarRange) {
                $weekEnd = $weekEnd->min($calendarRange['end']);
            }

            $masters = StrategicCalendarOccurrenceExpander::baseQueryForRange(
                StrategicCalendarItem::query()->forCompany($company)->with(['company:id,name', 'companies:id,name', 'attachments']),
                $today,
                $weekEnd,
            )->orderBy('occurs_on')->orderBy('id')->get();

            $upcomingExpanded = StrategicCalendarOccurrenceExpander::expandCollection(
                $masters,
                $today,
                $weekEnd,
                'client.strategic-calendar.attachment-download',
            );

            $upcomingCalendar = StrategicCalendarClientEnricher::enrich(
                $upcomingExpanded,
                $company,
                $today,
                $weekEnd,
            )
                ->filter(fn (array $row) => ($row['occurs_on'] ?? '') >= $today->toDateString())
                ->sortBy([['occurs_on', 'asc'], ['kind', 'asc']])
                ->take(7)
                ->values();
        }

        $calendarKindLabels = collect(StrategicCalendarItemKind::cases())->mapWithKeys(
            fn (StrategicCalendarItemKind $k) => [$k->value => $k->label()]
        );

        $dashboardCalendar = null;
        if ($company && $company->hasStrategicCalendarEnabled()) {
            $requestedYear = max(2000, min(2100, (int) $request->input('cal_year', now()->year)));
            $requestedMonth = max(1, min(12, (int) $request->input('cal_month', now()->month)));
            $view = StrategicCalendarPeriod::resolveClientView($company, $requestedYear, $requestedMonth);
            $calYear = $view['year'];
            $calMonth = $view['month'];

            $monthStart = Carbon::create($calYear, $calMonth, 1)->startOfDay();
            $monthEnd = $monthStart->copy()->endOfMonth()->endOfDay();

            $range = $view['range'];
            $queryStart = $range ? max($monthStart, $range['start']) : $monthStart;
            $queryEnd = $range ? min($monthEnd, $range['end']) : $monthEnd;

            $masters = StrategicCalendarOccurrenceExpander::baseQueryForRange(
                StrategicCalendarItem::query()->forCompany($company)->with(['company:id,name', 'companies:id,name', 'attachments']),
                $queryStart,
                $queryEnd,
            )->orderBy('occurs_on')->orderBy('id')->get();

            $items = StrategicCalendarOccurrenceExpander::expandCollection(
                $masters,
                $queryStart,
                $queryEnd,
                'client.strategic-calendar.attachment-download',
            );
            $items = StrategicCalendarClientEnricher::enrich($items, $company, $queryStart, $queryEnd);

            $dashboardCalendar = [
                'year' => $calYear,
                'month' => $calMonth,
                'items' => $items,
                'kindLabels' => $calendarKindLabels,
                'visiblePeriod' => $view['visiblePeriod'],
                'canNavigatePrev' => $view['canNavigatePrev'],
                'canNavigateNext' => $view['canNavigateNext'],
            ];
        }

        $actionPlanHref = $resultsVisible ? route('nr1.'.($lastSurvey->usesReviewFlow() ? 'plano-de-acao' : 'parecer'), ['campanha' => $lastSurvey->id]) : null;

        $activeHiringProcessesCount = 0;
        $user = $request->user();
        if ($user?->isCompanyAdmin()) {
            $activeHiringProcessesCount = HiringProcess::query()
                ->where('company_id', $companyId)
                ->where('current_stage', '!=', HiringProcessStage::Contratacao->value)
                ->count();
        }

        return Inertia::render('Client/Dashboard', [
            'activeSurveys' => $activeSurveys,
            'lastSurvey' => $lastSurvey,
            'bandLabels' => $lastSurvey ? Nr1BandLabels::forSurvey($lastSurvey) : Nr1BandLabels::labels(),
            'overallRisk' => $overall,
            'lastCampaign' => [
                'completion_rate' => $completionRate,
                'section_results' => $sectionResults,
            ],
            'pendingComplaintsCount' => $pendingComplaintsCount,
            'activeHiringProcessesCount' => $activeHiringProcessesCount,
            'openActionPlanCount' => $openActionPlanCount,
            'openActionPlanItems' => $openActionPlanItems,
            'pendingTasks' => $pendingTasks,
            'upcomingCalendar' => $upcomingCalendar,
            'calendarKindLabels' => $calendarKindLabels,
            'actionPlanHref' => $actionPlanHref,
            'complaintsPublicUrl' => $complaintsPublicUrl,
            'suggestionsPublicUrl' => $suggestionsPublicUrl,
            'dashboardCalendar' => $dashboardCalendar,
            'teamInvite' => $this->teamInvite($request),
            'ownerInvite' => $this->ownerInvite($request),
        ]);
    }

    /**
     * Card «Link do empresário» (PRD 7.14): só para company_admin, da empresa do workspace ativo.
     *
     * @return array<string, mixed>|null
     */
    private function ownerInvite(Request $request): ?array
    {
        $user = $request->user();
        $company = $user?->isCompanyAdmin() ? $user->contextCompany() : null;
        if ($company === null) {
            return null;
        }

        $summary = app(PerceptionOwnerLinks::class)->summary($company);

        return $summary + [
            'company_name' => $company->name,
            'qr_url' => $summary['active'] ? route('client.owner-invite.qr') : null,
        ];
    }

    /**
     * Card «Convide sua equipe» (PRD 7.14): só para company_admin, da empresa do workspace ativo.
     *
     * @return array<string, mixed>|null
     */
    private function teamInvite(Request $request): ?array
    {
        $user = $request->user();
        $company = $user?->isCompanyAdmin() ? $user->contextCompany() : null;
        // Sem o NR-1 na empresa o link não leva a pesquisa nenhuma: o card não é oferecido.
        if ($company === null || ! $company->hasNr1Enabled()) {
            return null;
        }

        $summary = app(PerceptionEmployeeLinks::class)->summary($company);

        return $summary + [
            'company_name' => $company->name,
            'qr_url' => $summary['active'] ? route('client.team-invite.qr') : null,
            'can_release' => ! $summary['released'] && app(PerceptionWelcome::class)->completed($user),
        ];
    }
}
