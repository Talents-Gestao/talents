<?php

declare(strict_types=1);

namespace App\Support\Admin;

use App\Enums\AdminPermissionModule;
use App\Enums\FinancePayableStatus;
use App\Enums\HiringProcessStage;
use App\Enums\LandingInterestSource;
use App\Enums\PermissionAction;
use App\Enums\ProposalLostReason;
use App\Models\AdminDashboardSettings;
use App\Models\CommercialProposal;
use App\Models\CommercialSale;
use App\Models\CommercialSaleInstallment;
use App\Models\Company;
use App\Models\CompanyMethodology;
use App\Models\FinancePayable;
use App\Models\HiringProcess;
use App\Models\LandingInterestSubmission;
use App\Models\StrategicCalendarItem;
use App\Models\Subscription;
use App\Models\TaskBoard;
use App\Models\TaskCard;
use App\Models\TaskChecklistItem;
use App\Models\User;
use App\Support\Commercial\ProposalListStatus;
use App\Support\Finance\FinanceCashflowMetrics;
use App\Support\StrategicCalendarLeaveEnricher;
use App\Support\StrategicCalendarOccurrenceExpander;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

final class AdminHomeDashboardBuilder
{
    /**
     * @return array{
     *     finance: array<string, mixed>,
     *     operation_today: list<array<string, mixed>>,
     *     tasks_today: list<array<string, mixed>>,
     *     admin_tasks_open: int,
     *     kpis: array<string, mixed>,
     *     leads_by_source: list<array{key: string, label: string, count: int}>,
     *     leads_this_month: int,
     *     funnel: list<array{key: string, label: string, count: int, href: string}>,
     *     funnel_lost: array{count: int, href: string, items: list<array{key: string, name: string, count: int, responses: list<array<string, mixed>>}>},
     *     funnel_all: list<array{key: string, label: string, count: int, href: string}>,
     *     funnel_lost_all: array{count: int, href: string, items: list<array{key: string, name: string, count: int, responses: list<array<string, mixed>>}>},
     *     monthly_goal: array{
     *         current_cents: int,
     *         goal_cents: int,
     *         percent: float,
     *         sellers: list<array{id: int, name: string, current_cents: int, percent: float}>
     *     }
     * }
     */
    public function build(?User $viewer = null): array
    {
        $today = Carbon::today()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();

        $cashflow = app(FinanceCashflowMetrics::class);

        $receiveThisMonthCents = $cashflow->scheduledDueBetweenCents($monthStart, $monthEnd);
        $receivedThisMonthCents = $cashflow->receivedBetweenCents($monthStart, $monthEnd);
        $toReceiveCents = $cashflow->toReceiveCents();

        $payablesPendingCents = (int) FinancePayable::query()
            ->where('status', FinancePayableStatus::Pending)
            ->sum('amount_cents');

        $forecastCents = $receiveThisMonthCents - $payablesPendingCents;

        $dayEnd = $today->copy()->endOfDay();
        $todayMasters = StrategicCalendarOccurrenceExpander::baseQueryForRange(
            StrategicCalendarItem::query()->with(['company:id,name', 'companies:id,name']),
            $today,
            $dayEnd,
        )->orderBy('occurs_on')->orderBy('id')->get();

        $operationToday = StrategicCalendarOccurrenceExpander::expandCollection(
            $todayMasters,
            $today,
            $dayEnd,
        );
        $operationToday = StrategicCalendarLeaveEnricher::enrich(
            $operationToday,
            $today,
            $dayEnd,
        )->take(6)->values()->map(static function (array $item): array {
            $time = self::extractTimeRange($item['description'] ?? null);

            return [
                'id' => $item['id'],
                'title' => $item['title'],
                'time' => $time['start'] ?? null,
                'kind' => is_array($item['kind'] ?? null) ? ($item['kind']['value'] ?? null) : ($item['kind'] ?? null),
                'company_name' => $item['company']['name'] ?? null,
            ];
        })->all();

        $adminTasksOpen = $this->adminOpenTasksCount();
        $tasksToday = $this->adminTasksToday($today, $viewer);

        $activeCompanies = Company::query()->where('is_active', true)->count();
        $newCompaniesMonth = Company::query()
            ->where('created_at', '>=', $monthStart)
            ->count();
        $prevMonthStart = $monthStart->copy()->subMonth();
        $prevMonthEnd = $monthStart->copy()->subSecond();
        $newCompaniesPrevMonth = Company::query()
            ->whereBetween('created_at', [$prevMonthStart, $prevMonthEnd])
            ->count();
        $newCompaniesDeltaPct = $newCompaniesPrevMonth > 0
            ? (int) round(100 * ($newCompaniesMonth - $newCompaniesPrevMonth) / $newCompaniesPrevMonth)
            : ($newCompaniesMonth > 0 ? 100 : 0);

        $mrrCents = (int) Subscription::query()
            ->where('status', 'active')
            ->where(function ($q) use ($today) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $today->toDateString());
            })
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->sum('plans.price_monthly_cents');

        // Meta mensal — realizado: parcelas pagas no mês (caixa), vendedores comerciais.
        // Pendentes/futuras entram só no mês em que forem recebidas (paid_at).
        $revenueMonthCents = $this->monthlyGoalRevenueCents($monthStart, $monthEnd);

        $goalCents = AdminDashboardSettings::resolvedMonthlyRevenueGoalCents();
        $goalPercent = $goalCents > 0 ? round(100 * $revenueMonthCents / $goalCents, 0) : 0.0;
        $revenueBySeller = $this->monthlyGoalRevenueBySeller($monthStart, $monthEnd, $goalCents);

        $openHiring = HiringProcess::query()
            ->where('current_stage', '!=', HiringProcessStage::Contratacao->value)
            ->count();
        $closedHiring = HiringProcess::query()
            ->where('current_stage', HiringProcessStage::Contratacao->value)
            ->count();

        $avgHiringDays = $this->averageHiringDays();

        $activeMethodology = CompanyMethodology::query()->where('is_active', true)->count();

        $leadsBySource = $this->leadsBySource($monthStart);
        $leadsThisMonth = (int) collect($leadsBySource)->sum('count');

        $funnelMonth = $this->proposalFunnelForPeriod($monthStart, $monthEnd);
        $funnelAll = $this->proposalFunnelForPeriod(null, null);

        $home = [
            'finance' => [
                'receive_this_month_cents' => $receiveThisMonthCents,
                'received_cents' => $receivedThisMonthCents,
                'to_receive_cents' => $toReceiveCents,
                'payables_cents' => $payablesPendingCents,
                'forecast_cents' => $forecastCents,
            ],
            'operation_today' => $operationToday,
            'tasks_today' => $tasksToday,
            'admin_tasks_open' => $adminTasksOpen,
            'kpis' => [
                'active_clients' => $activeCompanies,
                'active_clients_delta' => $newCompaniesMonth,
                'new_clients_month' => $newCompaniesMonth,
                'new_clients_delta_pct' => $newCompaniesDeltaPct,
                'mrr_cents' => $mrrCents,
                'revenue_month_cents' => $revenueMonthCents,
                'revenue_goal_pct' => $goalPercent,
                'avg_hiring_days' => $avgHiringDays,
                'hiring_open' => $openHiring,
                'hiring_closed' => $closedHiring,
                'methodology_active' => $activeMethodology,
            ],
            'leads_by_source' => $leadsBySource,
            // Contexto do mês: também é a base (%) do funil comercial (visão «Neste mês»).
            'leads_this_month' => $leadsThisMonth,
            'funnel' => $funnelMonth['stages'],
            'funnel_lost' => $funnelMonth['lost'],
            'funnel_all' => $funnelAll['stages'],
            'funnel_lost_all' => $funnelAll['lost'],
            'monthly_goal' => [
                'current_cents' => $revenueMonthCents,
                'goal_cents' => $goalCents,
                'percent' => min(100.0, $goalPercent),
                'sellers' => $revenueBySeller,
            ],
        ];

        return $viewer === null ? $home : self::onlyAllowedFor($viewer, $home);
    }

    /**
     * Módulo (ver) exigido por bloco do Painel. O Painel é aberto a todo membro da Equipe, mas cada bloco só vai a quem
     * tem o módulo de origem do dado; o Admin Talents (Owner) recebe tudo. Bloco sem permissão sai como null.
     *
     * @return array<string, AdminPermissionModule>
     */
    public static function blockModules(): array
    {
        return [
            // Caixa do mês e previsão (a receber, recebido, a pagar).
            'finance' => AdminPermissionModule::FinanceiroResumo,
            // Meta mensal: parcelas de venda pagas no mês (caixa), por vendedor comercial.
            'monthly_goal' => AdminPermissionModule::FinanceiroVendas,
            'funnel' => AdminPermissionModule::ComercialPropostas,
            'funnel_lost' => AdminPermissionModule::ComercialPropostas,
            'funnel_all' => AdminPermissionModule::ComercialPropostas,
            'funnel_lost_all' => AdminPermissionModule::ComercialPropostas,
            'leads_by_source' => AdminPermissionModule::LandingInterest,
            'tasks_today' => AdminPermissionModule::Tarefas,
            'admin_tasks_open' => AdminPermissionModule::Tarefas,
            'operation_today' => AdminPermissionModule::StrategicCalendar,
        ];
    }

    /**
     * Módulo (ver) exigido por indicador da grade «Visão consolidada».
     *
     * @return array<string, AdminPermissionModule>
     */
    public static function kpiModules(): array
    {
        return [
            'active_clients' => AdminPermissionModule::Companies,
            'active_clients_delta' => AdminPermissionModule::Companies,
            'new_clients_month' => AdminPermissionModule::Companies,
            'new_clients_delta_pct' => AdminPermissionModule::Companies,
            'mrr_cents' => AdminPermissionModule::FinanceiroResumo,
            'revenue_month_cents' => AdminPermissionModule::FinanceiroVendas,
            'revenue_goal_pct' => AdminPermissionModule::FinanceiroVendas,
            'avg_hiring_days' => AdminPermissionModule::SolidesAcompanhamento,
            'hiring_open' => AdminPermissionModule::SolidesAcompanhamento,
            'hiring_closed' => AdminPermissionModule::SolidesAcompanhamento,
            'methodology_active' => AdminPermissionModule::Methodology,
        ];
    }

    /**
     * @param  array<string, mixed>  $home
     * @return array<string, mixed>
     */
    private static function onlyAllowedFor(User $viewer, array $home): array
    {
        $can = static fn (AdminPermissionModule $module): bool => $viewer->canAccessAdmin($module, PermissionAction::View);

        foreach (self::blockModules() as $key => $module) {
            if (! $can($module)) {
                $home[$key] = null;
            }
        }

        $home['kpis'] = array_filter(
            $home['kpis'],
            static fn (string $key): bool => ! isset(self::kpiModules()[$key]) || $can(self::kpiModules()[$key]),
            ARRAY_FILTER_USE_KEY,
        );

        // Base (%) do funil e contexto dos leads: vai junto com qualquer um dos dois.
        if ($home['funnel'] === null && $home['leads_by_source'] === null) {
            $home['leads_this_month'] = null;
        }

        return $home;
    }

    /**
     * Funil comercial num intervalo informado pelo usuário (inclusive as duas datas), com a mesma
     * regra de contagens independentes de «Neste mês» e «Total».
     *
     * @return array{
     *     stages: list<array{key: string, label: string, count: int, href: string}>,
     *     lost: array{count: int, href: string, items: list<array{key: string, name: string, count: int, responses: list<array<string, mixed>>}>}
     * }
     */
    public function funnelForRange(Carbon $start, Carbon $end): array
    {
        return $this->proposalFunnelForPeriod($start->copy()->startOfDay(), $end->copy()->endOfDay());
    }

    private function adminOpenTasksCount(): int
    {
        $boardIds = TaskBoard::query()->whereNull('company_id')->pluck('id');
        if ($boardIds->isEmpty()) {
            return 0;
        }

        return TaskCard::query()
            ->whereHas('list', fn ($q) => $q->whereIn('board_id', $boardIds))
            ->where('is_archived', false)
            ->whereNull('completed_at')
            ->count();
    }

    /**
     * Realizado da Meta mensal: soma de parcelas de vendas pagas em [monthStart, monthEnd].
     * Vendedor comercial; vendas canceladas excluídas. Pendentes não entram até o pagamento.
     */
    private function monthlyGoalRevenueCents(Carbon $monthStart, Carbon $monthEnd): int
    {
        return (int) $this->monthlyGoalPaidInstallmentsQuery($monthStart, $monthEnd)
            ->sum('commercial_sale_installments.paid_amount_cents');
    }

    /**
     * Contribuição de cada vendedor comercial para a meta do mês (mesma regra de caixa da venda geral).
     *
     * @return list<array{id: int, name: string, current_cents: int, percent: float}>
     */
    private function monthlyGoalRevenueBySeller(Carbon $monthStart, Carbon $monthEnd, int $goalCents): array
    {
        $totalsBySellerId = $this->monthlyGoalPaidInstallmentsQuery($monthStart, $monthEnd)
            ->join('commercial_sales', 'commercial_sales.id', '=', 'commercial_sale_installments.sale_id')
            ->join('users', 'users.id', '=', 'commercial_sales.seller_id')
            ->groupBy('commercial_sales.seller_id')
            ->selectRaw('commercial_sales.seller_id as seller_id, COALESCE(SUM(commercial_sale_installments.paid_amount_cents), 0) as total_cents')
            ->pluck('total_cents', 'seller_id')
            ->mapWithKeys(static fn (mixed $cents, mixed $sellerId): array => [(int) $sellerId => (int) $cents]);

        $sellerIdsWithRevenue = $totalsBySellerId->keys()->all();

        $sellers = User::query()
            ->where('is_commercial', true)
            ->where(function ($query) use ($sellerIdsWithRevenue): void {
                $query->where('is_active', true);
                if ($sellerIdsWithRevenue !== []) {
                    $query->orWhereIn('id', $sellerIdsWithRevenue);
                }
            })
            ->get(['id', 'name']);

        return $sellers
            ->map(static function (User $seller) use ($totalsBySellerId, $goalCents): array {
                $current = (int) ($totalsBySellerId[$seller->id] ?? 0);
                $percent = $goalCents > 0 ? round(100 * $current / $goalCents, 1) : 0.0;

                return [
                    'id' => (int) $seller->id,
                    'name' => (string) $seller->name,
                    'current_cents' => $current,
                    'percent' => $percent,
                ];
            })
            ->sortBy([
                ['current_cents', 'desc'],
                ['name', 'asc'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return Builder<CommercialSaleInstallment>
     */
    private function monthlyGoalPaidInstallmentsQuery(Carbon $monthStart, Carbon $monthEnd)
    {
        return CommercialSaleInstallment::query()
            ->where('commercial_sale_installments.status', CommercialSaleInstallment::STATUS_PAGO)
            ->whereBetween('commercial_sale_installments.paid_at', [$monthStart, $monthEnd])
            ->whereHas('sale', static function ($query): void {
                $query
                    ->where('status', '!=', CommercialSale::STATUS_CANCELADA)
                    ->whereHas('seller', static fn ($sellerQuery) => $sellerQuery->where('is_commercial', true));
            });
    }

    /**
     * «Tarefas · hoje»: o que vence hoje (ou já venceu) nos quadros Admin (sem company_id), para o usuário.
     * - Cartões abertos (não arquivados, não concluídos) com due_date <= hoje em que ele é membro ou criador.
     * - Etapas de checklist não concluídas com due_date <= hoje, em cartão aberto, em que ele é o responsável
     *   ou membro do cartão.
     * Um cartão aparece uma vez, com as etapas do dia agrupadas nele. Sem due_date não entra. Limite 6.
     * "Hoje" é a data no fuso da aplicação (America/Sao_Paulo); due_date é coluna date.
     *
     * @return list<array{id: int, title: string, list_name: string|null, board_name: string|null, board_id: int|null, due_date: string, steps: list<array{id: int, text: string, due_date: string}>, href: string|null}>
     */
    private function adminTasksToday(Carbon $today, ?User $viewer): array
    {
        $userId = $viewer?->id;
        if (! $userId) {
            return [];
        }

        $boardIds = TaskBoard::query()->whereNull('company_id')->pluck('id');
        if ($boardIds->isEmpty()) {
            return [];
        }

        $todayStr = $today->toDateString();
        $openAdminCard = static fn ($q) => $q
            ->whereHas('list', fn ($list) => $list->whereIn('board_id', $boardIds))
            ->where('is_archived', false)
            ->whereNull('completed_at');

        $cards = TaskCard::query()
            ->with(['list:id,board_id,name', 'list.board:id,name'])
            ->tap($openAdminCard)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $todayStr)
            ->where(fn ($q) => $q
                ->whereHas('members', fn ($m) => $m->where('users.id', $userId))
                ->orWhere('created_by_user_id', $userId))
            ->get()
            ->keyBy('id');

        $steps = TaskChecklistItem::query()
            ->with('checklist:id,task_card_id')
            ->where('is_completed', false)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $todayStr)
            ->whereHas('checklist.card', $openAdminCard)
            ->where(fn ($q) => $q
                ->where('assignee_user_id', $userId)
                ->orWhereHas('checklist.card.members', fn ($m) => $m->where('users.id', $userId)))
            ->orderBy('due_date')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (TaskChecklistItem $item) => (int) $item->checklist->task_card_id);

        $missing = $steps->keys()->diff($cards->keys())->all();
        if ($missing !== []) {
            TaskCard::query()
                ->with(['list:id,board_id,name', 'list.board:id,name'])
                ->whereIn('id', $missing)
                ->get()
                ->each(fn (TaskCard $card) => $cards->put($card->id, $card));
        }

        return $cards
            ->map(static function (TaskCard $card) use ($steps, $todayStr): array {
                $cardSteps = ($steps->get($card->id) ?? collect())
                    ->map(static fn (TaskChecklistItem $item): array => [
                        'id' => (int) $item->id,
                        'text' => (string) $item->text,
                        'due_date' => $item->due_date->toDateString(),
                    ])
                    ->values()
                    ->all();
                $dates = array_filter([
                    $card->due_date?->toDateString(),
                    ...array_column($cardSteps, 'due_date'),
                ]);
                $boardId = $card->list?->board_id ? (int) $card->list->board_id : null;

                return [
                    'id' => (int) $card->id,
                    'title' => (string) $card->title,
                    'list_name' => $card->list?->name,
                    'board_name' => $card->list?->board?->name,
                    'board_id' => $boardId,
                    'due_date' => $dates === [] ? $todayStr : min($dates),
                    'steps' => $cardSteps,
                    'href' => $boardId
                        ? route('admin.tarefas.quadros.show', ['board' => $boardId, 'cartao' => $card->id])
                        : null,
                ];
            })
            ->sortBy([['due_date', 'asc'], ['id', 'asc']])
            ->take(6)
            ->values()
            ->all();
    }

    private function averageHiringDays(): ?int
    {
        $closed = HiringProcess::query()
            ->where('current_stage', HiringProcessStage::Contratacao->value)
            ->get(['created_at', 'updated_at']);

        if ($closed->isEmpty()) {
            return null;
        }

        $avg = $closed->avg(static fn (HiringProcess $p) => $p->created_at?->diffInDays($p->updated_at ?? now()) ?? 0);

        return (int) round((float) $avg);
    }

    /**
     * @return list<array{key: string, label: string, count: int}>
     */
    private function leadsBySource(Carbon $monthStart): array
    {
        $counts = LandingInterestSubmission::query()
            ->where('created_at', '>=', $monthStart)
            ->selectRaw('source, count(*) as c')
            ->groupBy('source')
            ->pluck('c', 'source');

        $rows = [];
        foreach (LandingInterestSource::cases() as $case) {
            $rows[] = [
                'key' => $case->value,
                'label' => $case->label(),
                'count' => (int) ($counts[$case->value] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Funil comercial (coorte por data de criação).
     * Com $start/$end: restringe ao intervalo. Sem datas: histórico completo.
     *
     * Contagens = volumes reais. A % no front é conversão acumulada
     * (produto das taxas entre etapas consecutivas) — só diminui ou estabiliza.
     * - Leads: landing_interest_submissions
     * - Qualificação: leads com is_qualified = true
     * - Proposta: commercial_proposals
     * - Fechada: propostas do cohort aprovadas OU com venda (sem double-count)
     * - Perdido (card): propostas do cohort com list_status ended
     *
     * @return array{
     *     stages: list<array{key: string, label: string, count: int, href: string}>,
     *     lost: array{count: int, href: string, items: list<array{key: string, name: string, count: int, responses: list<array<string, mixed>>}>}
     * }
     */
    private function proposalFunnelForPeriod(?Carbon $start, ?Carbon $end): array
    {
        $scoped = $start !== null && $end !== null;
        $from = $scoped ? $start->toDateString() : null;
        $to = $scoped ? $end->toDateString() : null;

        $leadsQuery = LandingInterestSubmission::query();
        $qualifiedQuery = LandingInterestSubmission::query()->where('is_qualified', true);
        $proposalsQuery = CommercialProposal::query()
            ->with([
                'sale:id,proposal_id',
                'seller:id,name',
            ]);

        if ($scoped) {
            $leadsQuery->whereBetween('created_at', [$start, $end]);
            $qualifiedQuery->whereBetween('created_at', [$start, $end]);
            $proposalsQuery->whereBetween('created_at', [$start, $end]);
        }

        $leadsCount = (int) $leadsQuery->count();
        $qualifiedCount = (int) $qualifiedQuery->count();

        $cohort = $proposalsQuery->get([
            'id',
            'code',
            'client_name',
            'is_closed',
            'list_status',
            'lost_reason',
            'lost_reason_notes',
            'seller_id',
            'created_at',
        ]);

        $proposalCount = $cohort->count();

        $closedCount = 0;
        $lostCount = 0;
        /** @var array<string, array{name: string, responses: list<array<string, mixed>>}> $lostByClient */
        $lostByClient = [];

        foreach ($cohort as $proposal) {
            $status = ProposalListStatus::for($proposal);
            $hasSale = $proposal->sale !== null;

            if ($status !== ProposalListStatus::ENDED
                && ($status === ProposalListStatus::CLOSED || $proposal->is_closed || $hasSale)
            ) {
                $closedCount++;
            }

            if ($status === ProposalListStatus::ENDED) {
                $lostCount++;
                $clientName = trim((string) ($proposal->client_name ?? '')) !== ''
                    ? (string) $proposal->client_name
                    : 'Cliente sem nome';
                $bucketKey = mb_strtolower($clientName);
                $reasonKey = is_string($proposal->lost_reason) && $proposal->lost_reason !== ''
                    ? $proposal->lost_reason
                    : null;
                $reasonLabel = $reasonKey !== null
                    ? (ProposalLostReason::tryFrom($reasonKey)?->label() ?? $reasonKey)
                    : 'Sem motivo';

                if (! isset($lostByClient[$bucketKey])) {
                    $lostByClient[$bucketKey] = [
                        'name' => $clientName,
                        'responses' => [],
                    ];
                }

                $lostByClient[$bucketKey]['responses'][] = [
                    'id' => (int) $proposal->id,
                    'code' => (string) ($proposal->code ?? ''),
                    'lost_reason' => $reasonKey,
                    'lost_reason_label' => $reasonLabel,
                    'lost_reason_notes' => $proposal->lost_reason_notes,
                    'seller_name' => $proposal->seller?->name ?: 'Sem vendedor',
                    'created_at' => $proposal->created_at?->toIso8601String(),
                ];
            }
        }

        $proposalQueryParams = $scoped
            ? ['created_from' => $from, 'created_to' => $to]
            : [];
        $closedQueryParams = array_merge(['status' => 'fechadas'], $proposalQueryParams);
        $lostQueryParams = array_merge(['status' => 'perdidas'], $proposalQueryParams);

        $stages = [
            [
                'key' => 'leads',
                'label' => 'Leads',
                'count' => $leadsCount,
                'href' => route('admin.landing-interest.index'),
            ],
            [
                'key' => 'qualified',
                'label' => 'Qualificação',
                'count' => $qualifiedCount,
                'href' => route('admin.landing-interest.index'),
            ],
            [
                'key' => 'proposal',
                'label' => 'Proposta',
                'count' => $proposalCount,
                'href' => $this->proposalsIndexHref($proposalQueryParams),
            ],
            [
                'key' => 'closed',
                'label' => 'Fechada',
                'count' => $closedCount,
                'href' => $this->proposalsIndexHref($closedQueryParams),
            ],
        ];

        $lostItems = collect($lostByClient)
            ->map(static function (array $group, string $key): array {
                return [
                    'key' => $key,
                    'name' => $group['name'],
                    'count' => count($group['responses']),
                    'responses' => $group['responses'],
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();

        return [
            'stages' => $stages,
            'lost' => [
                'count' => $lostCount,
                'href' => $this->proposalsIndexHref($lostQueryParams),
                'items' => $lostItems,
            ],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    private function proposalsIndexHref(array $query): string
    {
        return route('admin.comercial.propostas.index', $query);
    }

    /**
     * @return array{start: string, end: string}|null
     */
    private static function extractTimeRange(?string $description): ?array
    {
        if ($description === null || $description === '') {
            return null;
        }

        if (! preg_match('/Hor[áa]rio:\s*(\d{1,2}:\d{2})\s*[–\-—]\s*(\d{1,2}:\d{2})/iu', $description, $m)) {
            return null;
        }

        return [
            'start' => str_pad($m[1], 5, '0', STR_PAD_LEFT),
            'end' => str_pad($m[2], 5, '0', STR_PAD_LEFT),
        ];
    }
}
