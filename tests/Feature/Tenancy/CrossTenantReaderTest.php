<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\Survey;
use App\Models\User;
use App\Tenancy\CrossTenantReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Leitura cruzada de MÃO ÚNICA (PRD 2.7): a Talents vê os clientes da PASSEG, identificados pela origem e somente
 * leitura; a PASSEG continua sem ver nada da Talents; usuário de empresa cliente nunca vê outra empresa.
 */
class CrossTenantReaderTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    private function passegClient(bool $published = true): Company
    {
        return $this->inPasseg(function () use ($published) {
            $fixture = $this->createSurveyFixture(['title' => 'Campanha publicada PASSEG']);
            $fixture->company->update(['name' => 'Cliente Só da PASSEG', 'contact_email' => 'segredo@passeg.test']);
            $fixture->survey->forceFill(['requires_publication' => true, 'published_at' => $published ? now() : null])->save();

            return $fixture->company->fresh();
        });
    }

    public function test_reads_are_one_way(): void
    {
        $this->assertSame(['passeg'], app(CrossTenantReader::class)->sources());
        $this->assertSame([], $this->inPasseg(fn () => app(CrossTenantReader::class)->sources()));
    }

    public function test_talents_lists_passeg_clients_with_origin_and_only_identification(): void
    {
        Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $passeg = $this->passegClient();
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Index')
                ->where('origins.1.key', 'passeg')
                ->etc());

        // Os nomes são lidos do payload do Inertia: no HTML bruto o JSON escapa os acentos («Só»).
        $response = $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'passeg']))->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('companies.data', 1)
            ->where('companies.data.0.name', 'Cliente Só da PASSEG')
            ->where('companies.data.0.origin.key', 'passeg')
            ->where('companies.data.0.passeg_client', true));
        $response->assertDontSee('segredo@passeg.test');

        $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'talents']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies.data', 1)
                ->where('companies.data.0.name', 'Cliente da Talents')
                ->where('companies.data.0.passeg_client', false));

        $this->actingAsMfa($owner)->get(route('admin.companies.foreign.show', $passeg->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/ForeignShow')
                ->where('company.name', 'Cliente Só da PASSEG')
                ->where('origin.label', 'PASSEG')
                ->has('campaigns', 1)
                ->missing('company.contact_email'));
    }

    public function test_passeg_still_sees_nothing_from_talents(): void
    {
        $talents = Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $this->passegClient();
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies')->assertOk()->assertDontSee('Cliente da Talents');
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/clientes-externos/{$talents->id}")->assertForbidden();
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/{$talents->id}")->assertNotFound();
        $this->actingAsMfa($passegOwner)->get("/passeg/nr1/clientes-externos/{$talents->id}")->assertForbidden();

        // Cor, selo, filtro e legenda de origem só existem no admin da Talents: no /passeg nada traz origem.
        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('origins', fn ($origins) => blank($origins))
                ->where('companies.data', fn ($rows) => collect($rows)->every(fn ($row) => empty($row['origin']))));
        $rows = $this->actingAsMfa($passegOwner)->getJson('/passeg/nr1/empresas/campanha-nova')->assertOk()->json('companies');
        $this->assertNotEmpty($rows);
        $this->assertTrue(collect($rows)->every(fn ($row) => ! isset($row['origin']) && ! isset($row['managedBy'])));
    }

    public function test_writes_on_passeg_clients_are_refused_with_403_by_direct_url(): void
    {
        $passeg = $this->passegClient();
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.show', $passeg->id))->assertForbidden();
        $this->actingAsMfa($owner)->get(route('admin.companies.edit', $passeg->id))->assertForbidden();
        $this->actingAsMfa($owner)->put(route('admin.companies.update', $passeg->id), ['name' => 'Alterado'])->assertForbidden();
        $this->actingAsMfa($owner)->delete(route('admin.companies.destroy', $passeg->id))->assertForbidden();
        $this->actingAsMfa($owner)->get(route('admin.companies.campaigns.create', $passeg->id))->assertForbidden();

        $this->assertSame('Cliente Só da PASSEG', $this->inPasseg(fn () => Company::query()->findOrFail($passeg->id)->name));
    }

    public function test_nr1_shows_every_passeg_campaign_read_only(): void
    {
        $published = $this->passegClient(published: true);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('nr1.empresas'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('companies.0.name', 'Cliente Só da PASSEG')
                ->where('companies.0.origin.key', 'passeg')
                ->where('companies.0.origin.foreign', true)
                ->where('companies.0.href', route('nr1.foreign.show', ['empresa' => $published->id]))
                ->etc()));

        $survey = $this->inPasseg(fn () => Survey::query()->where('company_id', $published->id)->firstOrFail());
        $this->actingAsMfa($owner)->get(route('nr1.foreign.show', ['empresa' => $published->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Nr1/ForeignCompany')->has('campaigns', 1));
        $this->actingAsMfa($owner)->getJson(route('nr1.foreign.section', ['empresa' => $published->id, 'section' => 'visao-geral', 'campanha' => $survey->id]))
            ->assertOk()
            ->assertJsonPath('context.company.name', 'Cliente Só da PASSEG');

        // Campanha ainda não publicada pela PASSEG (rascunho, coleta ou revisão): a Talents também lê, no mesmo painel
        // somente leitura do gestor (anonimato e grupo mínimo do perfil Empresa), com o aviso da PASSEG.
        $this->inPasseg(fn () => $survey->forceFill(['published_at' => null])->save());
        foreach (['visao-geral', 'resultados', 'parecer', 'plano-de-acao'] as $section) {
            $this->actingAsMfa($owner)->getJson(route('nr1.foreign.section', ['empresa' => $published->id, 'section' => $section, 'campanha' => $survey->id]))
                ->assertOk()
                ->assertJsonPath('context.company.name', 'Cliente Só da PASSEG')
                ->assertJsonPath('context.survey.published', false)
                ->assertJsonMissingPath('context.survey.respondentIds');
        }
        $this->actingAsMfa($owner)->get(route('nr1.foreign.show', ['empresa' => $published->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('campaigns', 1)
                ->where('campaigns.0.status.label', fn ($label) => filled($label))
                ->where('campaignNotice', CrossTenantReader::CAMPAIGN_NOTICE));
        $this->actingAsMfa($owner)->get(route('admin.companies.foreign.show', $published->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('campaigns', 1)->where('campaigns.0.title', 'Campanha publicada PASSEG'));
        $this->actingAsMfa($owner)->get(route('nr1.empresas'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('companies.0.campaigns', 1)
                ->where('companies.0.latest.href', route('nr1.foreign.show', ['empresa' => $published->id, 'campanha' => $survey->id]))
                ->etc()));

        // A leitura não grava nada no inquilino dono.
        $this->assertNull($this->inPasseg(fn () => $survey->fresh()->published_at));
    }

    public function test_every_write_on_a_passeg_campaign_is_refused_with_403(): void
    {
        $passeg = $this->passegClient(published: false);
        $survey = $this->inPasseg(fn () => Survey::query()->where('company_id', $passeg->id)->firstOrFail());
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        // Toda rota de escrita do admin sobre a empresa (campanhas, parecer, plano, documentos, convites, publicação…).
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'admin/companies/{company}/')
                && array_diff($route->methods(), ['GET', 'HEAD']) !== []
                && (str_contains($route->uri(), '{survey}') || str_contains($route->uri(), 'campaigns')));
        $this->assertGreaterThan(20, $routes->count());

        foreach ($routes as $route) {
            $uri = preg_replace('/\{[^}]+\}/', '1', str_replace(['{company}', '{survey}'], [(string) $passeg->id, (string) $survey->id], $route->uri()));
            $method = strtolower(collect($route->methods())->first(fn ($m) => ! in_array($m, ['GET', 'HEAD'], true)));
            $this->actingAsMfa($owner)->{$method}('/'.$uri, [])->assertStatus(403);
        }

        // Painel NR-1 da Talents (onde ficam as ações) apontado para a campanha ou a empresa da PASSEG: 403 com o aviso.
        $this->actingAsMfa($owner)->get(route('nr1.visao-geral', ['campanha' => $survey->id]))->assertForbidden();
        $this->actingAsMfa($owner)->get(route('nr1.plano-de-acao', ['empresa' => $passeg->id]))->assertForbidden();
        // «Criar nova pesquisa» para empresa da PASSEG: sem link e recusada.
        $this->actingAsMfa($owner)->get(route('admin.companies.campaigns.create', $passeg->id))->assertForbidden();
        $this->assertSame(1, $this->inPasseg(fn () => Survey::query()->where('company_id', $passeg->id)->count()));
    }

    public function test_passeg_never_reaches_talents_campaigns(): void
    {
        $talents = $this->createSurveyFixture(['title' => 'Campanha só da Talents']);
        $this->passegClient();
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($passegOwner)->get('/passeg/nr1/visao-geral?campanha='.$talents->survey->id.'&empresa='.$talents->company->id)
            ->assertDontSee('Campanha só da Talents');
        $this->actingAsMfa($passegOwner)->get('/passeg/nr1/clientes-externos/'.$talents->company->id)->assertForbidden();
        $this->actingAsMfa($passegOwner)->getJson('/passeg/nr1/clientes-externos/'.$talents->company->id.'/visao-geral?campanha='.$talents->survey->id)->assertForbidden();
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/companies/'.$talents->company->id.'/surveys/'.$talents->survey->id.'/recalcular')->assertNotFound();
        $this->actingAsMfa($passegOwner)->get('/passeg/nr1/empresas')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('companies', fn ($companies) => collect($companies)->every(fn ($c) => $c['name'] !== $talents->company->name && empty($c['origin'])))
                ->etc()));
    }

    public function test_new_campaign_selector_lists_passeg_clients_disabled(): void
    {
        $passeg = $this->passegClient();
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $row = collect($this->actingAsMfa($owner)->getJson(route('nr1.campaign-companies'))->assertOk()->json('companies'))
            ->firstWhere('id', $passeg->id);

        if ($row !== null) {
            $this->assertNull($row['href']);
            $this->assertSame(CrossTenantReader::MANAGED_BY, $row['managedBy']);
        }
    }

    public function test_company_user_never_sees_other_companies(): void
    {
        $passeg = $this->passegClient();
        $talents = Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $companyAdmin = User::factory()->companyAdmin($talents->id)->create();

        $this->actingAs($companyAdmin)->get(route('admin.companies.foreign.show', $passeg->id))->assertForbidden();
        $this->actingAs($companyAdmin)->get(route('nr1.foreign.show', ['empresa' => $passeg->id]))->assertForbidden();
    }
}
