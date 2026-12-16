<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\Survey;
use App\Models\User;
use App\Tenancy\CrossTenantReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Clientes da PASSEG na Talents, de MÃO ÚNICA (PRD 2.7): a equipe da Talents vê e opera os clientes da PASSEG, nas
 * listas misturadas e identificadas pela origem, com as telas normais (dados no contexto da PASSEG,
 * RecordTenantContext); a PASSEG continua sem ver nada da Talents; usuário de empresa cliente nunca vê outra empresa.
 * A escrita de ponta a ponta está em TalentsActsOnPassegDataTest.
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
            $fixture->company->update(['name' => 'Cliente Só da PASSEG', 'contact_email' => 'gestor@passeg.test']);
            $fixture->survey->forceFill(['requires_publication' => true, 'published_at' => $published ? now() : null])->save();
            $fixture->company->departments()->create(['name' => 'Operação', 'is_active' => true]);

            return $fixture->company->fresh();
        });
    }

    public function test_reads_are_one_way(): void
    {
        $this->assertSame(['passeg'], app(CrossTenantReader::class)->sources());
        $this->assertSame([], $this->inPasseg(fn () => app(CrossTenantReader::class)->sources()));
    }

    public function test_talents_lists_passeg_clients_mixed_with_origin_and_opens_the_normal_record(): void
    {
        Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $passeg = $this->passegClient();
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Index')
                ->has('companies.data', 2)
                ->where('origins.1.key', 'passeg')
                ->etc());

        // Os nomes são lidos do payload do Inertia: no HTML bruto o JSON escapa os acentos («Só»).
        $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'passeg']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies.data', 1)
                ->where('companies.data.0.name', 'Cliente Só da PASSEG')
                ->where('companies.data.0.origin.key', 'passeg')
                ->missing('companies.data.0.origin.url')
                ->where('companies.data.0.passeg_client', true)
                ->etc());

        $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'talents']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies.data', 1)
                ->where('companies.data.0.name', 'Cliente da Talents')
                ->where('companies.data.0.passeg_client', false)
                ->etc());

        // Ficha e edição normais, com os dados da PASSEG e a moldura da Talents (sem aviso de somente leitura).
        $this->actingAsMfa($owner)->get(route('admin.companies.show', $passeg->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Show')
                ->where('company.name', 'Cliente Só da PASSEG')
                ->where('tenant.key', 'talents')
                ->where('tenant.record', ['key' => 'passeg', 'label' => 'PASSEG'])
                ->etc());
        $this->actingAsMfa($owner)->get(route('admin.companies.edit', $passeg->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Edit')->etc());
        $this->actingAsMfa($owner)->get(route('admin.companies.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tenantOptions', [['key' => 'passeg', 'label' => 'PASSEG']])->etc());

        // Endereço antigo da ficha somente leitura: só redireciona.
        $this->actingAsMfa($owner)->get(route('admin.companies.foreign.show', $passeg->id))
            ->assertRedirect(route('admin.companies.show', $passeg->id));
    }

    public function test_passeg_still_sees_nothing_from_talents(): void
    {
        $talents = Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $this->passegClient();
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies')->assertOk()->assertDontSee('Cliente da Talents');
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/{$talents->id}")->assertNotFound();
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/{$talents->id}/edit")->assertNotFound();
        $this->actingAsMfa($passegOwner)->put("/passeg/admin/companies/{$talents->id}", ['name' => 'Alterada'])->assertNotFound();
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/clientes-externos/{$talents->id}")
            ->assertRedirect('/passeg/admin/companies/'.$talents->id);
        $this->actingAsMfa($passegOwner)->get("/passeg/nr1/visao-geral?empresa={$talents->id}")->assertDontSee('Cliente da Talents');
        // Nem o campo «Cliente de» da Nova empresa: o /passeg não cadastra na Talents.
        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tenantOptions', [])->etc());
        $this->assertSame('Cliente da Talents', $talents->fresh()->name);

        // Cor, selo, filtro e legenda de origem só existem no admin da Talents: no /passeg nada traz origem.
        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('origins', fn ($origins) => blank($origins))
                ->where('companies.data', fn ($rows) => collect($rows)->every(fn ($row) => empty($row['origin'])))
                ->where('tenant.record', null)
                ->etc());
        $rows = $this->actingAsMfa($passegOwner)->getJson('/passeg/nr1/empresas/campanha-nova')->assertOk()->json('companies');
        $this->assertNotEmpty($rows);
        $this->assertTrue(collect($rows)->every(fn ($row) => ! isset($row['origin'])));
    }

    public function test_nr1_opens_every_passeg_campaign_in_the_normal_panel(): void
    {
        $passeg = $this->passegClient(published: false);
        $survey = $this->inPasseg(fn () => Survey::query()->where('company_id', $passeg->id)->firstOrFail());
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        // Escolha da empresa: cartão verde «PASSEG», link do painel normal na raiz da Talents.
        $this->actingAsMfa($owner)->get(route('nr1.empresas'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('companies.0.name', 'Cliente Só da PASSEG')
                ->where('companies.0.origin.key', 'passeg')
                ->where('companies.0.href', route('nr1.visao-geral', ['empresa' => $passeg->id], false))
                ->where('companies.0.latest.href', route('nr1.visao-geral', ['empresa' => $passeg->id, 'campanha' => $survey->id], false))
                ->etc()));

        // Painel normal, campanha ainda não publicada inclusive (a Talents trabalha nela), com os dados da PASSEG.
        foreach (['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'campanha'] as $section) {
            $this->actingAsMfa($owner)->get(route('nr1.'.$section, ['empresa' => $passeg->id, 'campanha' => $survey->id]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('tenant.record.key', 'passeg')->etc());
        }

        // A empresa em foco fica lembrada na sessão da Talents: sem ?empresa=, o painel segue nos dados da PASSEG.
        $this->actingAsMfa($owner)->get(route('nr1.resultados'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tenant.record.key', 'passeg')->etc());

        // Endereço antigo do painel somente leitura: só redireciona ao painel normal.
        $this->actingAsMfa($owner)->get(route('nr1.foreign.show', ['empresa' => $passeg->id, 'campanha' => $survey->id]))
            ->assertRedirect(route('nr1.visao-geral', ['empresa' => $passeg->id, 'campanha' => $survey->id]));
    }

    public function test_new_campaign_selector_lists_passeg_clients_enabled(): void
    {
        $passeg = $this->passegClient();
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $row = collect($this->actingAsMfa($owner)->getJson(route('nr1.campaign-companies'))->assertOk()->json('companies'))
            ->firstWhere('id', $passeg->id);

        $this->assertNotNull($row);
        $this->assertSame('passeg', $row['origin']['key']);
        $this->assertSame(route('admin.companies.campaigns.create', $passeg->id), $row['href']);
        $this->assertArrayNotHasKey('managedBy', $row);

        // O formulário abre com os modelos do catálogo da PASSEG.
        $this->actingAsMfa($owner)->get($row['href'])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tenant.record.key', 'passeg')->etc());
    }

    public function test_passeg_never_reaches_talents_campaigns(): void
    {
        $talents = $this->createSurveyFixture(['title' => 'Campanha só da Talents']);
        $this->passegClient();
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($passegOwner)->get('/passeg/nr1/visao-geral?campanha='.$talents->survey->id.'&empresa='.$talents->company->id)
            ->assertDontSee('Campanha só da Talents');
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/companies/'.$talents->company->id.'/surveys/'.$talents->survey->id.'/recalcular')->assertNotFound();
        $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies/'.$talents->company->id.'/campanhas/criar')->assertNotFound();
        $this->actingAsMfa($passegOwner)->get('/passeg/nr1/empresas')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('companies', fn ($companies) => collect($companies)->every(fn ($c) => $c['name'] !== $talents->company->name && empty($c['origin'])))
                ->etc()));
    }

    public function test_company_user_never_sees_other_companies(): void
    {
        $passeg = $this->passegClient();
        $talents = Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $companyAdmin = User::factory()->companyAdmin($talents->id)->create();

        // Recusa (403 ou 404, conforme a rota): o registro não existe para o usuário de empresa.
        $this->assertContains($this->actingAs($companyAdmin)->get(route('admin.companies.show', $passeg->id))->getStatusCode(), [403, 404]);
        $this->actingAs($companyAdmin)->get(route('nr1.visao-geral', ['empresa' => $passeg->id]))->assertDontSee('Cliente Só da PASSEG');
        $this->actingAs($companyAdmin)->get(route('admin.companies.foreign.show', $passeg->id))->assertForbidden();
    }
}
