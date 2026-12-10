<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\User;
use App\Tenancy\TenantModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;

/**
 * Admin do /passeg (PRD 2.7): só NR-1, Clientes e Configuração (Geral, Equipe, Empresa); o resto some do menu e
 * responde 404, também para o Owner; a primeira tela é Clientes; nenhum link ou redirect perde o prefixo /passeg.
 * A Talents não muda.
 */
class PassegAdminModulesTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    public function test_passeg_menu_has_only_nr1_and_talents_has_no_restriction(): void
    {
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $talentsOwner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenant.menu', ['companies', 'nr1'])
                ->where('tenant.modules', ['nr1', 'companies'])
                ->where('tenant.admin_routes', fn ($routes) => collect($routes)->contains('admin.companies.*')
                    && ! collect($routes)->contains(fn ($p) => str_starts_with((string) $p, 'admin.financeiro'))
                    && ! collect($routes)->contains(fn ($p) => str_starts_with((string) $p, 'admin.settings')))
                ->where('tenant.admin_routes_excluded', fn ($routes) => collect($routes)->contains('admin.companies.rhid-metrics'))
                ->where('auth.user.admin_home_url', '/passeg/nr1/empresas'));

        $this->actingAsMfa($talentsOwner)->get('/admin/companies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenant.modules', null)
                ->where('tenant.menu', null)
                ->where('tenant.admin_routes', null)
                ->where('tenant.admin_routes_excluded', null)
                ->where('auth.user.admin_home_url', '/admin/dashboard'));
    }

    public function test_first_screen_after_login_is_the_nr1_company_choice_and_home_leads_there(): void
    {
        $this->inPasseg(fn () => User::factory()->talentsOwner()->create([
            'email' => 'dona@passeg.test', 'password' => Hash::make('Senha-Passeg-2026!'), 'password_set_at' => now(),
        ]));

        $login = $this->post('/passeg/login', ['email' => 'dona@passeg.test', 'password' => 'Senha-Passeg-2026!']);
        $this->assertStringEndsWith('/passeg/nr1/empresas', (string) $login->headers->get('Location'));

        $owner = $this->inPasseg(fn () => User::query()->where('email', 'dona@passeg.test')->firstOrFail());
        $home = $this->actingAsMfa($owner)->get('/passeg/admin/dashboard');
        $home->assertRedirect();
        $this->assertStringEndsWith('/passeg/nr1/empresas', (string) $home->headers->get('Location'));
    }

    /**
     * Varredura: toda tela GET do admin (sem parâmetro) no /passeg pelo Owner. Fora dos 3 módulos: 404. Dentro: a
     * mesma resposta da Talents. Nenhum redirect perde o /passeg nem leva ao login estando autenticado (Talents ou
     * /passeg). Na Talents, nenhuma tela fica em 404 por causa da restrição.
     */
    public function test_admin_routes_outside_the_modules_are_refused_and_redirects_keep_the_prefix(): void
    {
        Queue::fake();
        Company::query()->create(['name' => 'Cliente Talents', 'is_active' => true]);
        $talentsOwner = User::factory()->talentsOwner()->mfaVerified()->create();
        $passegOwner = $this->inPasseg(function () {
            Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]);

            return User::factory()->talentsOwner()->mfaVerified()->create();
        });

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true)
                && str_starts_with((string) $route->getName(), 'admin.')
                && ! str_contains($route->uri(), '{'))
            ->unique(fn (RoutingRoute $route) => $route->uri())
            ->values();
        $this->assertGreaterThan(50, $routes->count());

        $refused = 0;
        $problems = [];
        $allowed = fn (string $name) => $this->inPasseg(fn () => TenantModules::allowsAdminRoute($name));
        foreach ($routes as $route) {
            $uri = '/'.ltrim($route->uri(), '/');
            $name = (string) $route->getName();
            $passeg = $this->actingAsMfa($passegOwner)->get('/passeg'.$uri);

            if (! $allowed($name)) {
                $refused++;
                if ($passeg->getStatusCode() !== 404) {
                    $problems[] = "/passeg{$uri} ({$name}): esperado 404, veio {$passeg->getStatusCode()}";
                }

                continue;
            }

            if ($passeg->isRedirect()) {
                $location = (string) $passeg->headers->get('Location');
                $path = (string) (parse_url($location, PHP_URL_PATH) ?? $location);
                if ($path !== '/passeg' && ! str_starts_with($path, '/passeg/')) {
                    $problems[] = "/passeg{$uri}: redirect sem o prefixo ({$location})";
                }
                if (str_ends_with($path, '/login')) {
                    $problems[] = "/passeg{$uri}: autenticado e mandado ao login ({$location})";
                }
            }
        }

        // Talents: a restrição não toca em nada (nenhuma tela do admin vira 404 por ela).
        foreach ($routes as $route) {
            $uri = '/'.ltrim($route->uri(), '/');
            $talents = $this->actingAsMfa($talentsOwner)->get($uri);
            if ($talents->getStatusCode() === 404) {
                $problems[] = "{$uri}: 404 na Talents";
            }
            if ($talents->isRedirect() && str_ends_with((string) parse_url((string) $talents->headers->get('Location'), PHP_URL_PATH), '/login')) {
                $problems[] = "{$uri}: Talents autenticada mandada ao login";
            }
        }

        $this->assertGreaterThan(20, $refused, 'A maioria dos módulos do admin fica de fora no /passeg.');
        $this->assertSame([], $problems);
    }

    public function test_modules_outside_the_list_are_refused_even_for_the_owner(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        foreach ([
            '/passeg/admin/financeiro', '/passeg/admin/comercial/propostas', '/passeg/admin/feedbacks',
            '/passeg/admin/tarefas/quadros', '/passeg/admin/calendario-estrategico', '/passeg/admin/survey-templates',
            '/passeg/admin/frases-do-dia', '/passeg/admin/comercial/processos', '/passeg/admin/avaliacoes-clientes',
            '/passeg/admin/interessados-landing', '/passeg/admin/contratacao/vagas', '/passeg/admin/ponto',
            // Configuração inteira (Geral, IA, Equipe, Empresa) e o que saiu da gestão de empresas.
            '/passeg/admin/settings', '/passeg/admin/ai-settings', '/passeg/admin/users', '/passeg/admin/empresa-talents',
            '/passeg/admin/colaboradores', '/passeg/admin/regulamento-interno', '/passeg/admin/plans',
            '/passeg/admin/methodology-templates',
        ] as $url) {
            $this->actingAsMfa($owner)->get($url)->assertNotFound();
        }
        $this->actingAsMfa($owner)->post('/passeg/admin/frases-do-dia', ['text' => 'x'])->assertNotFound();
        // Marca só pelo config: a tela de marca (e o envio dela) não existe no /passeg.
        $this->actingAsMfa($owner)->post('/passeg/admin/settings/marca', ['name' => 'X', 'primary_color' => '#000000'])->assertNotFound();

        $company = $this->inPasseg(fn () => Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]));
        $this->actingAsMfa($owner)->get("/passeg/admin/companies/{$company->id}/rhid-metrics")->assertNotFound();

        // Gestão das empresas e NR-1: abertos pelo fluxo do NR-1, sem item no menu.
        foreach (['/passeg/admin/companies', '/passeg/admin/companies/create', "/passeg/admin/companies/{$company->id}",
            "/passeg/admin/companies/{$company->id}/users", '/passeg/nr1/empresas'] as $url) {
            $this->actingAsMfa($owner)->get($url)->assertOk();
        }
    }

    public function test_company_page_in_passeg_has_no_shortcut_to_hidden_modules(): void
    {
        [$owner, $company] = $this->inPasseg(fn () => [
            User::factory()->talentsOwner()->mfaVerified()->create(),
            Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]),
        ]);

        $this->actingAsMfa($owner)->get('/passeg/admin/companies/'.$company->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.shortcuts', function ($shortcuts) {
                $keys = collect($shortcuts)->pluck('key')->all();
                $hrefs = collect($shortcuts)->pluck('href')->all();

                return array_intersect($keys, ['ponto', 'colaboradores', 'regulamento', 'mapa', 'avaliacoes', 'ferias', 'destaques', 'denuncias']) === []
                    && in_array('nr1', $keys, true)
                    && in_array('users', $keys, true)
                    && collect($hrefs)->every(fn ($h) => str_contains((string) $h, '/passeg/'));
            }));
    }

    public function test_nr1_panel_works_in_passeg_with_its_clients_and_brand(): void
    {
        [$owner, $company] = $this->inPasseg(fn () => [
            User::factory()->talentsOwner()->mfaVerified()->create(),
            Company::query()->create(['name' => 'Cliente NR-1 PASSEG', 'is_active' => true]),
        ]);
        Company::query()->create(['name' => 'Cliente NR-1 Talents', 'is_active' => true]);

        // Seletor de empresas do NR-1: abre no /passeg, com a marca e o prefixo dele (as empresas chegam por prop
        // adiada; o isolamento delas entre inquilinos é coberto pelo TenantRecordIsolationTest).
        $this->actingAsMfa($owner)->get('/passeg/nr1/empresas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Nr1/Companies')
                ->where('tenant.key', 'passeg')
                ->where('tenant.name', 'PASSEG')
                ->where('nr1Shell.adminUrl', fn ($url) => str_starts_with((string) $url, '/passeg/nr1')));

        // Item «NR-1» do menu: /passeg/nr1 leva ao painel do próprio inquilino, nunca à Talents.
        $entry = $this->actingAsMfa($owner)->get('/passeg/nr1');
        $this->assertContains($entry->getStatusCode(), [200, 302]);
        if ($entry->isRedirect()) {
            $this->assertStringContainsString('/passeg/nr1', (string) $entry->headers->get('Location'));
        }
        $this->assertNotNull($company->id);
    }

    public function test_ziggy_base_url_of_the_page_carries_the_tenant_prefix(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        // O route() dos templates parte desta URL base (resources/js/utils/tenantPath.js, ziggyBasePath). O Ziggy só
        // imprime a configuração completa na primeira página do processo: zera a marca para a suíte em lote.
        BladeRouteGenerator::$generated = false;
        $html = (string) $this->actingAsMfa($owner)->get('/passeg/admin/companies')->getContent();
        $this->assertMatchesRegularExpression('#Ziggy={"url":"[^"]*passeg"#', str_replace('\/', '/', $html));
    }
}
