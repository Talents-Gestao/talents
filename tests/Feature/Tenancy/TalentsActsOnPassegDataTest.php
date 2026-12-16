<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\Department;
use App\Models\Survey;
use App\Models\SurveyNr1Report;
use App\Models\TenantCrossAction;
use App\Models\User;
use App\Tenancy\TenantAuthorship;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Ponta a ponta da autonomia da Talents sobre os dados da PASSEG (PRD 2.7, RecordTenantContext): a equipe da Talents
 * edita a empresa da PASSEG, cria setor, campanha (catálogo da PASSEG), grava campo cifrado e arquivo e cadastra uma
 * empresa direto na PASSEG; o /passeg lê tudo normalmente, com o autor «Equipe Talents»; o e-mail sai como
 * «PASSEG - NR-1»; nenhum link da sessão da Talents leva ao /passeg; a PASSEG não alcança a Talents.
 */
class TalentsActsOnPassegDataTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    /** @var list<string> arquivos gravados no disco da PASSEG durante o teste */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $path) {
            $this->inPasseg(fn () => Storage::disk('local')->delete($path));
        }

        parent::tearDown();
    }

    public function test_talents_operates_passeg_data_and_passeg_reads_it_normally(): void
    {
        $fixture = $this->inPasseg(function () {
            $fixture = $this->createSurveyFixture(['title' => 'Campanha da PASSEG']);
            $fixture->company->update(['name' => 'Cliente da PASSEG']);

            return $fixture;
        });
        $company = $fixture->company;
        $passegTemplateId = (int) $fixture->survey->survey_template_id;
        $talentsCompany = Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create(['name' => 'Ana da Talents']);

        $from = [];
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$from) {
            foreach ($event->message->getFrom() as $address) {
                $from[] = $address->getName();
            }
        });

        // Ficha da empresa da PASSEG na sessão da Talents: abre normalmente, links na raiz da Talents.
        $show = $this->actingAsMfa($owner)->get(route('admin.companies.show', $company->id))->assertOk();
        $show->assertInertia(fn (Assert $page) => $page->where('company.name', 'Cliente da PASSEG')
            ->where('tenant.record.key', 'passeg')
            ->where('tenant.key', 'talents')
            ->etc());
        $this->assertNoPassegLink($show->getContent());
        // O canal público de denúncia dos colaboradores do cliente é da PASSEG (o token só existe lá).
        $show->assertInertia(fn (Assert $page) => $page->where('complaintsPublicUrl', fn ($url) => str_contains((string) $url, '/passeg/denuncia/'))->etc());

        // Edição, setor, campanha (modelo do catálogo da PASSEG), campo cifrado e arquivo.
        $this->actingAsMfa($owner)->put(route('admin.companies.update', $company->id), [
            'name' => 'Cliente da PASSEG editado',
            'contact_email' => 'gestor@cliente-passeg.test',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAsMfa($owner)->postJson(route('admin.companies.departments.store', $company->id), ['name' => 'Setor criado pela Talents'])
            ->assertSuccessful();

        $created = $this->actingAsMfa($owner)->post(route('admin.companies.campaigns.store', $company->id), [
            'survey_template_id' => $passegTemplateId,
            'title' => 'Campanha criada pela Talents',
            'status' => 'draft',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNoPassegLink((string) $created->headers->get('Location'));
        $this->assertStringStartsWith(url('/nr1/visao-geral'), (string) $created->headers->get('Location'));

        $this->actingAsMfa($owner)->put(route('admin.ponto.companies.settings.update', $company->id), [
            'rhid_email' => 'rh@cliente-passeg.test',
            'rhid_password' => 'senha-rhid-secreta',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAsMfa($owner)->put(route('admin.companies.surveys.action-plan.update', [$company->id, $fixture->survey->id]), [
            'executive_report_file' => UploadedFile::fake()->create('relatorio.pdf', 12, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Nova empresa cadastrada direto na PASSEG: convite com o remetente da PASSEG.
        $stored = $this->actingAsMfa($owner)->post(route('admin.companies.store'), [
            'cadastro_inquilino' => 'passeg',
            'name' => 'Nova empresa da PASSEG',
            'contact_email' => 'gestor@nova-passeg.test',
            'departments' => ['Operação'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNoPassegLink((string) $stored->headers->get('Location'));
        $this->assertContains('PASSEG - NR-1', $from);

        // Nada disso foi para a Talents.
        $this->assertSame(0, Company::query()->where('name', 'like', '%PASSEG%')->count());
        $this->assertSame(0, Survey::query()->where('title', 'Campanha criada pela Talents')->count());
        $this->assertSame(0, Department::query()->where('name', 'Setor criado pela Talents')->count());

        // O /passeg lê tudo normalmente, com a chave, o disco e o catálogo dele.
        $this->inPasseg(function () use ($company, $passegTemplateId, $owner) {
            $fresh = Company::query()->findOrFail($company->id);
            $this->assertSame('Cliente da PASSEG editado', $fresh->name);
            $this->assertSame('senha-rhid-secreta', $fresh->rhid_password);
            $this->assertTrue(Department::query()->where('company_id', $company->id)->where('name', 'Setor criado pela Talents')->exists());

            $survey = Survey::query()->where('title', 'Campanha criada pela Talents')->firstOrFail();
            $this->assertSame($passegTemplateId, (int) $survey->survey_template_id);
            $this->assertSame('passeg', $survey->tenant_key);

            $report = SurveyNr1Report::query()->where('company_id', $company->id)->whereNotNull('file_path')->firstOrFail();
            $this->files[] = $report->file_path;
            $this->assertTrue(Storage::disk('local')->exists($report->file_path));
            $this->assertSame(TenantAuthorship::NAME, $report->uploadedBy()->value('name'));
            $this->assertNotSame((int) $owner->id, (int) $report->uploaded_by);

            $this->assertTrue(Company::query()->where('name', 'Nova empresa da PASSEG')->exists());

            $audit = TenantCrossAction::query()->where('actor_email', $owner->email)->get();
            $this->assertGreaterThanOrEqual(6, $audit->count());
            $this->assertSame(['talents'], $audit->pluck('actor_tenant_key')->unique()->values()->all());
            $this->assertTrue($audit->contains('route_name', 'admin.companies.campaigns.store'));
        });

        // O arquivo não ficou no disco da Talents.
        $this->assertFalse(Storage::disk('local')->exists($this->files[0]));

        // No /passeg, a equipe dela abre as telas normalmente, com o autor «Equipe Talents» (sem FK quebrada).
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/{$company->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('company.name', 'Cliente da PASSEG editado')->etc());
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/{$company->id}/edit")->assertOk();
        $this->actingAsMfa($passegOwner)->get("/passeg/nr1/visao-geral?empresa={$company->id}")->assertOk();
        $this->actingAsMfa($passegOwner)->get('/passeg/nr1/empresas')->assertOk();

        // A PASSEG não alcança a Talents, nem pelo caminho de dados.
        $this->actingAsMfa($passegOwner)->get("/passeg/admin/companies/{$talentsCompany->id}")->assertNotFound();
        $this->actingAsMfa($passegOwner)->put("/passeg/admin/companies/{$talentsCompany->id}", ['name' => 'Invadida'])->assertNotFound();
        $this->actingAsMfa($passegOwner)->get("/passeg/nr1/visao-geral?empresa={$talentsCompany->id}")
            ->assertDontSee('Cliente da Talents');
        $this->assertSame('Cliente da Talents', $talentsCompany->fresh()->name);
    }

    public function test_lists_mix_passeg_clients_with_normal_links(): void
    {
        $fixture = $this->inPasseg(function () {
            $fixture = $this->createSurveyFixture(['title' => 'Campanha da PASSEG']);
            Department::query()->create(['company_id' => $fixture->company->id, 'name' => 'Operação', 'is_active' => true]);

            return $fixture;
        });
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $rows = $this->actingAsMfa($owner)->getJson(route('nr1.campaign-companies'))->assertOk()->json('companies');
        $row = collect($rows)->firstWhere('id', $fixture->company->id);
        $this->assertNotNull($row);
        $this->assertSame('passeg', $row['origin']['key']);
        $this->assertSame(route('admin.companies.campaigns.create', $fixture->company->id), $row['href']);
        $this->assertNoPassegLink(json_encode($rows));

        $index = $this->actingAsMfa($owner)->get(route('nr1.empresas'))->assertOk();
        $this->assertNoPassegLink($index->getContent());

        // Endereços antigos do modo leitura só redirecionam para as telas normais.
        $this->actingAsMfa($owner)->get(route('admin.companies.foreign.show', $fixture->company->id))
            ->assertRedirect(route('admin.companies.show', $fixture->company->id));
        $this->actingAsMfa($owner)->get(route('nr1.foreign.show', ['empresa' => $fixture->company->id]))
            ->assertRedirect(route('nr1.visao-geral', ['empresa' => $fixture->company->id]));
    }

    private function assertNoPassegLink(string $content): void
    {
        // Tela interna (admin, painel NR-1, login, workspaces) com o prefixo do inquilino, também escapada no JSON
        // (\/passeg\/admin…). Links públicos dos clientes da PASSEG (denúncia, pesquisa, jornada) são da PASSEG.
        preg_match_all('#.{0,80}\\\\?/passeg(?:\\\\?/(?:admin|nr1\\\\?/(?!jornada)|workspaces|login|logout|profile|perfil|dashboard)|["&?\s]|$).{0,20}#', $content, $matches);
        $this->assertSame([], $matches[0], 'Link de tela interna para o /passeg na sessão da Talents.');
    }
}
