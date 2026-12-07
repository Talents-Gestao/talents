<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\AdminDashboardSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Painel do admin: aberto a todo membro da Equipe, mas cada bloco só vai a quem tem o módulo de origem do dado
 * (AdminHomeDashboardBuilder::blockModules e kpiModules). O Admin Talents (Owner) recebe tudo.
 */
class PainelPorModuloTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @param  list<AdminPermissionModule>  $modules
     */
    private function member(array $modules = []): User
    {
        $user = User::factory()->superAdmin()->create();

        app(SyncAdminUserPermissions::class)->execute($user->talentsWorkspace(), array_map(
            static fn (AdminPermissionModule $module) => ['module' => $module->value, 'action' => PermissionAction::View->value],
            $modules,
        ));

        return $user->fresh();
    }

    public function test_member_without_grants_gets_no_finance_goal_funnel_leads_or_tasks(): void
    {
        $response = $this->actingAs($this->member())
            ->get(route('admin.dashboard', ['data_inicio' => now()->startOfMonth()->toDateString(), 'data_fim' => now()->toDateString()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('finance', null)
                ->where('monthlyGoal', null)
                ->where('funnel', null)
                ->where('funnelLost', null)
                ->where('funnelAll', null)
                ->where('funnelLostAll', null)
                ->where('leadsBySource', null)
                ->where('leadsThisMonth', null)
                ->where('tasksToday', null)
                ->where('adminTasksOpen', null)
                ->where('operationToday', null)
                ->where('kpis', [])
                ->missing('funnelRange')
                ->missing('funnelLostRange')
                ->missing('funnelRangePeriod'));

        // Varredura do payload: nenhum valor financeiro ou comercial vai para a página.
        $payload = json_encode($response->viewData('page')['props']);
        foreach (['receive_this_month_cents', 'to_receive_cents', 'payables_cents', 'forecast_cents', 'goal_cents', 'sellers', 'mrr_cents', 'revenue_month_cents'] as $key) {
            $this->assertStringNotContainsString('"'.$key.'"', (string) $payload, "O Painel de quem não tem o módulo não pode trazer «{$key}».");
        }
    }

    public function test_owner_gets_every_block(): void
    {
        $this->actingAs(User::factory()->talentsOwner()->create())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('finance.forecast_cents')
                ->has('monthlyGoal.sellers')
                ->has('funnel')
                ->has('funnelAll')
                ->has('leadsBySource')
                ->has('tasksToday')
                ->has('operationToday')
                ->has('kpis.mrr_cents')
                ->has('kpis.revenue_month_cents')
                ->has('kpis.active_clients')
                ->has('kpis.hiring_open')
                ->has('kpis.methodology_active'));
    }

    public function test_each_block_follows_its_own_module(): void
    {
        // Financeiro · Resumo: caixa e MRR; sem a meta (Financeiro · Vendas) nem o funil.
        $this->actingAs($this->member([AdminPermissionModule::FinanceiroResumo]))
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('finance.forecast_cents')
                ->has('kpis.mrr_cents')
                ->missing('kpis.revenue_month_cents')
                ->where('monthlyGoal', null)
                ->where('funnel', null)
                ->where('leadsBySource', null));

        // Financeiro · Vendas: meta (com o faturamento por vendedor) e faturamento do mês; sem o caixa.
        $this->actingAs($this->member([AdminPermissionModule::FinanceiroVendas]))
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('monthlyGoal.sellers')
                ->has('kpis.revenue_month_cents')
                ->where('finance', null)
                ->where('funnel', null));

        // Comercial · Gestão: o funil (e o filtro por período); sem leads nem financeiro.
        $this->actingAs($this->member([AdminPermissionModule::ComercialPropostas]))
            ->get(route('admin.dashboard', ['data_inicio' => now()->startOfMonth()->toDateString(), 'data_fim' => now()->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('funnel')
                ->has('funnelRange')
                ->has('leadsThisMonth')
                ->where('leadsBySource', null)
                ->where('finance', null)
                ->where('monthlyGoal', null));

        // Clientes · Leads: a origem dos leads; sem o funil.
        $this->actingAs($this->member([AdminPermissionModule::LandingInterest]))
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('leadsBySource')
                ->has('leadsThisMonth')
                ->where('funnel', null));

        // Tarefas e Calendário estratégico: cada um o seu cartão.
        $this->actingAs($this->member([AdminPermissionModule::Tarefas]))
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('tasksToday')
                ->has('adminTasksOpen')
                ->where('operationToday', null));

        $this->actingAs($this->member([AdminPermissionModule::StrategicCalendar]))
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('operationToday')
                ->where('tasksToday', null));
    }

    public function test_the_monthly_goal_is_only_changed_by_whoever_sees_it(): void
    {
        $this->actingAs($this->member())
            ->patch(route('admin.dashboard.monthly-goal.update'), ['goal_reais' => '50000'])
            ->assertForbidden();
        $this->assertNotSame(5_000_000, AdminDashboardSettings::current()->monthly_revenue_goal_cents);

        // Editar o Painel sem ver a meta (Financeiro · Vendas): 403.
        $dashboardEditor = User::factory()->superAdmin()->create();
        app(SyncAdminUserPermissions::class)->execute($dashboardEditor->talentsWorkspace(), [
            ['module' => AdminPermissionModule::Dashboard->value, 'action' => PermissionAction::Edit->value],
        ]);
        $this->actingAs($dashboardEditor->fresh())
            ->patch(route('admin.dashboard.monthly-goal.update'), ['goal_reais' => '50000'])
            ->assertForbidden();

        // Ver a meta sem editar o Painel: 403, como antes.
        $this->actingAs($this->member([AdminPermissionModule::FinanceiroVendas]))
            ->patch(route('admin.dashboard.monthly-goal.update'), ['goal_reais' => '50000'])
            ->assertForbidden();
        $this->assertNotSame(5_000_000, AdminDashboardSettings::current()->fresh()->monthly_revenue_goal_cents);

        // Os dois: grava.
        $both = User::factory()->superAdmin()->create();
        app(SyncAdminUserPermissions::class)->execute($both->talentsWorkspace(), [
            ['module' => AdminPermissionModule::Dashboard->value, 'action' => PermissionAction::Edit->value],
            ['module' => AdminPermissionModule::FinanceiroVendas->value, 'action' => PermissionAction::View->value],
        ]);
        $this->actingAs($both->fresh())
            ->patch(route('admin.dashboard.monthly-goal.update'), ['goal_reais' => '50000'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertSame(5_000_000, AdminDashboardSettings::current()->fresh()->monthly_revenue_goal_cents);
    }
}
