<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\Company;
use App\Models\Survey;
use App\Models\SurveyTemplate;
use App\Models\User;
use App\Services\Psychosocial\ReviewRoundService;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Tests\Support\CreatesSurveyFixtures;
use Tests\Support\CreatesV11Campaign;
use Tests\TestCase;

/**
 * Perfis: Admin Talents (Owner: acesso total, ignora a matriz), Usuário Talents (não-Owner: só o que a matriz permite,
 * com o Painel sempre liberado), Administrador da empresa (tudo da própria empresa, nos módulos contratados) e Usuário da
 * empresa (básico + o que for atribuído). Nenhuma permissão concedida leva um perfil da empresa ao /admin nem aos dados
 * de outra empresa.
 */
class ThreeProfilesAccessTest extends TestCase
{
    use CreatesSurveyFixtures;
    use CreatesV11Campaign;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Empresa com NR-1 contratado (Pesquisas, Relatórios, Planos, Usuários) e Feedbacks/Férias/Tarefas ligados. */
    private function company(string $name, string $cnpj): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'cnpj' => $cnpj,
            'is_active' => true,
            'complaints_public_token' => (string) Str::uuid(),
            'feedbacks_access' => true,
            'ferias_access' => true,
            'tasks_access' => true,
        ]);
        $this->subscribeCompanyToNr1($company);

        return $company->fresh();
    }

    private function surveyOf(Company $company): Survey
    {
        $template = SurveyTemplate::query()->create(['title' => 'Modelo '.$company->name, 'description' => null, 'is_active' => true]);
        $company->surveyTemplates()->attach($template->id);

        return Survey::query()->create([
            'company_id' => $company->id,
            'survey_template_id' => $template->id,
            'title' => 'Campanha '.$company->name,
            'public_token' => (string) Str::uuid(),
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'status' => 'active',
        ]);
    }

    /** Rotas GET do /admin sem parâmetro de rota (as telas de entrada de cada módulo). */
    private function adminIndexRoutes(): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('GET', $route->methods(), true)
                && str_starts_with($route->uri(), 'admin/')
                && ! str_contains($route->uri(), '{')
                && in_array('super_admin', $route->gatherMiddleware(), true))
            ->map(fn (Route $route) => '/'.$route->uri())
            ->values()
            ->all();
    }

    public function test_owner_without_grants_opens_every_admin_and_nr1_screen_including_opportunities(): void
    {
        $company = $this->company('Empresa Alfa', '10.000.000/0001-10');
        $this->surveyOf($company);
        $admin = User::factory()->talentsOwner()->create();
        $this->assertSame(0, $admin->talentsWorkspace()->adminPermissions()->count());

        $routes = $this->adminIndexRoutes();
        $this->assertGreaterThan(30, count($routes));
        foreach ($routes as $uri) {
            $status = $this->actingAs($admin)->get($uri)->getStatusCode();
            $this->assertNotSame(403, $status, "Admin Talents recebeu 403 em {$uri}");
        }

        // Inclusive as oportunidades NR-1 (Comercial) e todas as seções do painel NR-1 de qualquer empresa.
        $this->actingAs($admin)->get('/admin/oportunidades-nr1')->assertOk();
        $this->actingAs($admin)->get('/nr1/oportunidades')->assertOk();
        $this->actingAs($admin)->get('/nr1/empresas')->assertOk();
        foreach (['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'campanha'] as $section) {
            $this->assertNotSame(403, $this->actingAs($admin)->get('/nr1/'.$section.'?empresa='.$company->id)->getStatusCode(), $section);
        }
        $this->assertSame(Nr1Shell::PROFILE_TALENTS, Nr1Shell::viewerFor($admin));
    }

    public function test_talents_user_without_grants_sees_only_the_dashboard(): void
    {
        $company = $this->company('Empresa Ômega', '11.000.000/0001-11');
        $this->surveyOf($company);
        $user = User::factory()->superAdmin()->create(['is_owner' => false]);
        $this->assertFalse($user->isTalentsAdmin());
        $this->assertSame(0, $user->talentsWorkspace()->adminPermissions()->count());

        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
        foreach ([
            route('admin.financeiro.dashboard'),
            route('admin.financeiro.vendas.index'),
            route('admin.financeiro.comissoes.index'),
            route('admin.users.index'),
            route('admin.companies.index'),
            route('admin.nr1-opportunities.index'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }

        $this->assertNull(Nr1Shell::viewerFor($user));
        $this->actingAs($user)->get('/nr1/oportunidades')->assertForbidden();
        $this->actingAs($user)->get('/nr1/visao-geral?empresa='.$company->id)->assertForbidden();
    }

    public function test_inactive_admin_talents_or_without_talents_workspace_is_blocked(): void
    {
        $inactive = User::factory()->superAdmin()->create(['is_active' => false]);
        $this->actingAs($inactive)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($inactive)->get('/nr1/oportunidades')->assertForbidden();

        $workspaceOff = User::factory()->superAdmin()->create();
        $workspaceOff->talentsWorkspace()->update(['is_active' => false]);
        $this->actingAs($workspaceOff->fresh())->get(route('admin.dashboard'))->assertForbidden();

        // Ex-membro da Talents que só tem o vínculo da empresa: nunca entra no /admin.
        $company = $this->company('Empresa Beta', '20.000.000/0001-20');
        $former = User::factory()->superAdmin()->create();
        $former->workspaces()->where('workspace_type', WorkspaceType::Talents)->delete();
        $former->workspaces()->create(['workspace_type' => WorkspaceType::Company, 'company_id' => $company->id, 'role' => UserRole::CompanyUser, 'is_active' => true]);
        $this->actingAs($former->fresh())->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($former->fresh())->get(route('admin.companies.index'))->assertForbidden();
        $this->assertFalse($former->fresh()->isTalentsAdmin());
    }

    public function test_admin_talents_grants_and_revokes_a_module_for_a_company_user(): void
    {
        $company = $this->company('Empresa Gama', '30.000.000/0001-30');
        $admin = User::factory()->talentsOwner()->create();
        $user = User::factory()->companyUser($company->id)->create();
        $update = fn (array $permissions) => $this->actingAs($admin)->put(route('admin.companies.users.update', [$company, $user]), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => UserRole::CompanyUser->value,
            'is_active' => true,
            'permissions' => $permissions,
        ])->assertRedirect();

        $this->actingAs($user)->get(route('client.surveys.index'))->assertForbidden();

        $update([['module' => PermissionModule::Pesquisas->value, 'action' => PermissionAction::View->value]]);
        $this->actingAs($user->fresh())->get(route('client.surveys.index'))->assertOk();

        $update([]);
        $this->actingAs($user->fresh())->get(route('client.surveys.index'))->assertForbidden();
    }

    /** O Administrador da empresa recebe o que a empresa contrata: o Admin Talents liga/desliga o módulo na empresa. */
    public function test_admin_talents_grants_and_revokes_a_module_for_the_company_admin(): void
    {
        $company = $this->company('Empresa Delta', '40.000.000/0001-40');
        $companyAdmin = User::factory()->companyAdmin($company->id)->create();

        $company->update(['ferias_access' => false]);
        $this->actingAs($companyAdmin->fresh())->get(route('client.ferias.index'))->assertForbidden();

        $company->update(['ferias_access' => true]);
        $this->actingAs($companyAdmin->fresh())->get(route('client.ferias.index'))->assertOk();

        $company->update(['ferias_access' => false]);
        $this->actingAs($companyAdmin->fresh())->get(route('client.ferias.index'))->assertForbidden();
    }

    public function test_granted_permissions_never_reach_another_company_nor_the_admin(): void
    {
        $mine = $this->company('Empresa Minha', '50.000.000/0001-50');
        $other = $this->company('Empresa Outra', '60.000.000/0001-60');
        $otherSurvey = $this->surveyOf($other);

        $companyAdmin = User::factory()->companyAdmin($mine->id)->create();
        $companyUser = User::factory()->companyUser($mine->id)->create();
        $workspace = $companyUser->workspaces()->firstOrFail();
        foreach ([PermissionModule::Pesquisas, PermissionModule::Relatorios, PermissionModule::PlanosAcao] as $module) {
            foreach (PermissionAction::all() as $action) {
                $workspace->permissions()->create(['module' => $module->value, 'action' => $action->value]);
            }
        }

        foreach ([$companyAdmin, $companyUser] as $user) {
            // Dados de outra empresa: 404/403, nunca 200.
            $this->assertContains($this->actingAs($user)->get(route('client.surveys.show', $otherSurvey))->getStatusCode(), [403, 404]);
            $this->assertContains($this->actingAs($user)->get(route('client.surveys.edit', $otherSurvey))->getStatusCode(), [403, 404]);
            // O painel NR-1 da empresa ignora `empresa` de outra: continua na própria (sem a campanha alheia).
            $this->actingAs($user)->get('/nr1/visao-geral?empresa='.$other->id.'&campanha='.$otherSurvey->id)
                ->assertOk()->assertInertia(fn ($p) => $p->where('context.company.id', $mine->id)->where('context.survey', fn ($survey) => ($survey['id'] ?? null) !== $otherSurvey->id));
            $this->actingAs($user)->get('/nr1/empresas')->assertForbidden();
            $this->actingAs($user)->get('/nr1/oportunidades')->assertForbidden();

            // /admin: nunca, nem com permissão concedida.
            foreach (['/admin/dashboard', '/admin/companies', '/admin/users', '/admin/oportunidades-nr1', '/admin/companies/'.$other->id] as $uri) {
                $this->assertContains($this->actingAs($user)->get($uri)->getStatusCode(), [302, 403], $uri);
                $this->assertNotSame(200, $this->actingAs($user)->get($uri)->getStatusCode(), $uri);
            }
            $this->assertFalse($user->fresh()->isTalentsAdmin());
            $this->assertSame([], $user->fresh()->adminPermissionMatrixForFrontend());
        }
    }

    public function test_company_admin_reaches_everything_of_its_company(): void
    {
        $company = $this->company('Empresa Épsilon', '70.000.000/0001-70');
        $companyAdmin = User::factory()->companyAdmin($company->id)->create();

        foreach (['client.dashboard', 'client.surveys.index', 'client.feedbacks.index', 'client.ferias.index', 'client.usuarios.index', 'client.tarefas.index', 'client.departments.index'] as $name) {
            $this->actingAs($companyAdmin)->get(route($name))->assertOk();
        }
        $this->assertSame(['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'campanha'], array_column(Nr1Shell::sectionsFor($companyAdmin), 'key'));
    }

    public function test_company_user_gets_the_basic_plus_what_was_assigned(): void
    {
        $company = $this->company('Empresa Zeta', '80.000.000/0001-80');
        $user = User::factory()->companyUser($company->id)->create();

        // Básico (comportamento atual): painel, Feedbacks e Acompanhamento.
        $this->actingAs($user)->get(route('client.dashboard'))->assertOk();
        $this->actingAs($user)->get(route('client.feedbacks.index'))->assertOk();

        // Não atribuído: 403. Férias e Usuários são só do Administrador da empresa.
        foreach (['client.surveys.index', 'client.tarefas.index', 'client.ferias.index', 'client.usuarios.index'] as $name) {
            $this->actingAs($user)->get(route($name))->assertForbidden();
        }
        $this->assertSame([], Nr1Shell::sectionsFor($user));
        $this->actingAs($user)->get('/nr1/resultados')->assertForbidden();

        // Atribuído (Tarefas e Relatórios): passa a ver.
        $workspace = $user->workspaces()->firstOrFail();
        $workspace->permissions()->create(['module' => PermissionModule::Tarefas->value, 'action' => PermissionAction::View->value]);
        $workspace->permissions()->create(['module' => PermissionModule::Relatorios->value, 'action' => PermissionAction::View->value]);
        $this->actingAs($user->fresh())->get(route('client.tarefas.index'))->assertOk();
        $this->assertSame(['visao-geral', 'resultados', 'parecer'], array_column(Nr1Shell::sectionsFor($user->fresh()), 'key'));

        // Mesmo atribuído, Férias segue exclusiva do Administrador da empresa e o /admin continua fechado.
        $workspace->permissions()->create(['module' => PermissionModule::Ferias->value, 'action' => PermissionAction::View->value]);
        $this->actingAs($user->fresh())->get(route('client.ferias.index'))->assertForbidden();
        $this->actingAs($user->fresh())->get('/admin/users')->assertForbidden();
    }

    public function test_company_users_screen_shows_both_company_profiles_with_their_labels(): void
    {
        $company = $this->company('Empresa Eta', '90.000.000/0001-90');
        $companyAdmin = User::factory()->companyAdmin($company->id)->create(['name' => 'Ana Admin']);
        User::factory()->companyUser($company->id)->create(['name' => 'Bruno Usuário']);
        $other = $this->company('Empresa Teta', '91.000.000/0001-91');
        User::factory()->companyUser($other->id)->create(['name' => 'Carla Outra']);

        $this->actingAs($companyAdmin)->get(route('client.usuarios.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('users', 2)
                ->where('users.0.name', 'Ana Admin')->where('users.0.role_label', 'Administrador da empresa')
                ->where('users.1.name', 'Bruno Usuário')->where('users.1.role_label', 'Usuário'));
    }

    public function test_the_four_sensitive_nr1_actions_still_need_mfa_step_up_for_admin_talents(): void
    {
        $campaign = $this->v11Campaign(true);
        $campaign->survey->forceFill(['requires_publication' => true, 'published_at' => now()])->save();
        $company = $campaign->company->id;
        $survey = $campaign->survey->id;
        $admin = User::factory()->talentsOwner()->create();
        $round = app(ReviewRoundService::class)->start($campaign->survey->fresh(), $admin);

        $sensitive = [
            ['post', route('admin.companies.surveys.internal-review.store', [$company, $survey]), ['decision' => 'suficiente']],
            ['post', route('admin.companies.surveys.documents.publish', [$company, $survey, $round->id]), []],
            ['post', route('admin.companies.surveys.recalculate', [$company, $survey]), []],
            ['get', route('admin.companies.surveys.raw-export.csv', [$company, $survey]), []],
        ];

        foreach ($sensitive as [$method, $url, $data]) {
            $this->actingAs($admin)->{$method}($url, $data)->assertRedirect(route('mfa.enroll'));
        }

        $enrolled = User::factory()->talentsOwner()->mfaVerified()->create();
        foreach ($sensitive as [$method, $url, $data]) {
            $this->actingAs($enrolled)->{$method}($url, $data)->assertRedirect(route('mfa.challenge'));
        }
    }
}
