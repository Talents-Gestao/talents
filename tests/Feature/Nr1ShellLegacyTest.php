<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ActionPlan;
use App\Models\Company;
use App\Models\Department;
use App\Models\PsychosocialMeasure;
use App\Models\Survey;
use App\Models\SurveyAnswer;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Services\SurveyResultCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\Support\CreatesV11Campaign;
use Tests\TestCase;

/**
 * Etapa L: campanhas do modelo anterior (sem fluxo de revisão) dentro do shell NR-1. O shell reaproveita as props, o
 * acesso e o fluxo Diagnóstico/Parecer das telas antigas, que seguem intactas por URL direta. A publicação fica no parecer.
 */
class Nr1ShellLegacyTest extends TestCase
{
    use CreatesSurveyFixtures;
    use CreatesV11Campaign;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @return object{company: Company, survey: Survey, owner: User, admin: User} */
    private function legacy(array $surveyOverrides = []): object
    {
        $f = $this->createSurveyFixture($surveyOverrides);
        $department = Department::query()->create(['company_id' => $f->company->id, 'name' => 'Produção']);
        for ($i = 0; $i < 6; $i++) {
            $response = SurveyResponse::query()->create(['survey_id' => $f->survey->id, 'session_token' => (string) Str::uuid(), 'department_id' => $department->id, 'completed_at' => now()]);
            SurveyAnswer::query()->create(['survey_response_id' => $response->id, 'survey_template_question_id' => $f->question->id, 'value' => 3 + ($i % 3)]);
        }
        app(SurveyResultCalculator::class)->recalculate($f->survey->fresh());

        return (object) [
            'company' => $f->company,
            'survey' => $f->survey->fresh(),
            'owner' => User::factory()->talentsOwner()->create(),
            'admin' => User::factory()->companyAdmin($f->company->id)->create(),
        ];
    }

    public function test_talents_sees_the_legacy_laudo_inside_the_shell_with_the_same_props_as_the_old_pages(): void
    {
        $c = $this->legacy();
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];

        $this->actingAs($c->owner)->get(route('nr1.visao-geral', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('context.survey.id', $c->survey->id)
            ->where('section.legacy.notice', 'Pesquisa no modelo anterior')
            ->where('section.legacy.overview.minPerSector', 1)
            ->where('section.legacy.overview.publicationLabel', 'Rascunho — ainda não enviado')
            ->where('section.legacy.overview.lastPublication', null)
            ->where('section.legacy.overview.respondents', 6)
            ->has('section.legacy.overview.dimensions', 1)
            ->missing('section.overview')->where('section.kpis', []));

        $this->actingAs($c->owner)->get(route('nr1.resultados', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('section.legacy.results.panel.overall')->has('section.legacy.results.panel.deptSectionsByDepartment')
            ->has('section.legacy.results.panel.questionDistributions')->where('section.legacy.results.client', null)
            ->where('section.legacy.results.nextUrl', route('nr1.parecer'))->missing('section.results'));

        // «Parecer»: o Laudo (parecer técnico e publicação) e, por último, o Inventário (antes em Documentos), com o
        // histórico só para a Talents.
        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('section.legacy.documents.laudo.technicalOpinionGeneratePostUrl')->has('section.legacy.documents.laudo.publication')
            ->where('section.legacy.documents.laudo.company.id', $c->company->id)
            ->where('section.legacy.inventory.title', 'Inventário de Riscos Psicossocial')
            ->where('section.legacy.inventory.url', route('admin.companies.surveys.action-plan.document-pdf', [$c->company->id, $c->survey->id]))
            ->where('section.legacy.inventory.history', []));

        $this->actingAs($c->owner)->get(route('nr1.campanha', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.campaign.completed', 6)->has('section.legacy.campaign.period')->missing('section.campaign'));

        // Oportunidades é a fila comercial global: não depende do modelo da campanha em foco.
        $this->actingAs($c->owner)->get('/nr1/oportunidades?'.http_build_query($q))->assertOk()->assertInertia(fn (Assert $p) => $p->has('section.opportunities.queue')->missing('section.legacy'));

        // Plano de ação e Soluções também abrem no legado: o plano do parecer (só leitura) e os serviços com aviso honesto.
        $this->actingAs($c->owner)->get(route('nr1.plano-de-acao', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.plan.locked', false)->where('section.legacy.plan.items', [])->where('section.legacy.plan.action', null)->where('section.legacy.plan.editUrl', route('nr1.parecer')));
        $this->actingAs($c->owner)->get(route('nr1.plano-de-acao', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.solutions.legacy', true)->where('section.solutions.recommendations', [])->where('section.solutions.canRequest', false));
        // «Soluções Talents» (título e os três serviços) fica no fim da Visão geral, também no legado (só Talents).
        $this->actingAs($c->owner)->get(route('nr1.visao-geral', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.solutions.anchor', 'solucoes-talents')->has('section.solutions.cards', 3)->missing('section.solutions.recommendations'));
    }

    public function test_generated_measures_show_on_the_legacy_plan_for_talents_and_for_the_company_after_publish(): void
    {
        $c = $this->legacy();
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];
        PsychosocialMeasure::query()->create([
            'survey_id' => $c->survey->id,
            'company_id' => $c->company->id,
            'factor_label' => 'Demandas e sobrecarga',
            'evidence_basis' => PsychosocialMeasure::BASIS_QUESTIONNAIRE_INDICATION,
            'measure_description' => 'Organizar a carga da equipe do setor.',
            'origin' => PsychosocialMeasure::ORIGIN_ENGINE_SUGGESTION,
            'status' => PsychosocialMeasure::STATUS_TO_APPROVE,
        ]);

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.documents.laudo.actionMeasures.measures.0.measure_description', 'Organizar a carga da equipe do setor.'));

        $this->actingAs($c->owner)->get(route('nr1.plano-de-acao', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.plan.locked', false)
            ->where('section.legacy.plan.action.measures.0.measure_description', 'Organizar a carga da equipe do setor.')
            ->where('section.legacy.plan.action.measures.0.urls.suggestion', fn ($url) => is_string($url) && $url !== ''));

        $this->actingAs($c->admin)->get(route('nr1.plano-de-acao'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.plan.locked', true)
            ->where('section.legacy.plan.action', null));

        ActionPlan::query()->create([
            'company_id' => $c->company->id,
            'survey_id' => $c->survey->id,
            'admin_published_at' => now(),
        ]);

        $this->actingAs($c->admin)->get(route('nr1.plano-de-acao'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.plan.locked', false)
            ->where('section.legacy.plan.action.measures.0.measure_description', 'Organizar a carga da equipe do setor.')
            ->where('section.legacy.plan.action.fullUrl', null)
            ->where('section.legacy.plan.action.measures.0.urls.suggestion', null));
    }

    public function test_legacy_recommendations_follow_the_previous_questionnaire_sections(): void
    {
        $c = $this->legacy();
        // Preparação: o instrumento já se chamava assim antes da coleta. Pelo modelo, a trava do instrumento
        // (SurveyTemplateLock) recusa renomear seção de campanha que já coletou; por isso a gravação vai direto.
        DB::table('survey_template_sections')->where('id', $c->survey->template->sections()->first()->id)->update(['title' => 'Demandas']);

        $this->actingAs($c->owner)->get(route('nr1.plano-de-acao', [
            'empresa' => $c->company->id,
            'campanha' => $c->survey->id,
        ]))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.solutions.legacy', true)
            ->where('section.solutions.recommendations.0.factor', 'Demandas e Sobrecarga')
            ->where('section.solutions.recommendations.0.service_name', 'Diagnóstico Empresarial e Contratação de Talentos'));
    }

    public function test_the_company_sees_the_legacy_results_and_the_plan_only_as_the_old_pages_do(): void
    {
        $c = $this->legacy();

        $this->actingAs($c->admin)->get(route('nr1.resultados'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('context.company.id', $c->company->id)
            ->has('section.legacy.results.panel.overall')->has('section.legacy.results.client')
            ->where('section.legacy.results.recalculateUrl', route('client.surveys.recalculate', $c->survey->id))
            ->where('section.legacy.minPerSector', 1));

        // Parecer e plano: nada antes de publicar (a tela antiga mostra o bloqueio) e só os relatórios automáticos.
        $this->actingAs($c->admin)->get(route('nr1.parecer'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.documents.actionPlan.actionPlanLocked', true)->where('section.legacy.documents.actionPlan.plan', null)
            // 8 relatórios: o «Relatório executivo» saiu do painel (a rota do PDF continua para links já enviados).
            ->has('section.legacy.documents.reports', 8)->missing('section.legacy.documents.laudo')
            ->where('section.legacy.documents.reports', fn ($reports) => ! collect($reports)->contains('label', 'Relatório executivo')));

        ActionPlan::query()->create(['company_id' => $c->company->id, 'survey_id' => $c->survey->id, 'technical_opinion' => '<p>Parecer publicado</p>', 'admin_published_at' => now()]);
        $this->actingAs($c->admin)->get(route('nr1.parecer'))->assertInertia(fn (Assert $p) => $p
            ->where('section.legacy.documents.actionPlan.actionPlanLocked', false)->where('section.legacy.documents.actionPlan.plan.technical_opinion', '<p>Parecer publicado</p>')
            ->has('section.legacy.documents.reports', 9));

        // Nada do Talents chega à empresa.
        $json = (string) json_encode($this->actingAs($c->admin)->get(route('nr1.parecer'))->viewData('page')['props']['section']);
        $this->assertStringNotContainsString('technicalOpinionGeneratePostUrl', $json);
        $this->assertStringNotContainsString('aiGeneratePostUrl', $json);
    }

    public function test_the_shell_does_not_bypass_the_legacy_access_rules(): void
    {
        $c = $this->legacy(['requires_publication' => true]);
        $companyUser = User::factory()->companyUser($c->company->id)->create();

        // Exige publicação e ainda não publicada: a empresa não vê a campanha nem nada dela.
        $this->actingAs($c->admin)->get(route('nr1.resultados'))->assertInertia(fn (Assert $p) => $p
            ->where('context.survey', null)->where('context.awaitingPublication', true)->missing('section.legacy'));
        $this->actingAs($c->admin)->get(route('nr1.parecer', ['campanha' => $c->survey->id]))->assertInertia(fn (Assert $p) => $p->where('context.survey', null)->missing('section.legacy'));

        // company_user sem permissão nos módulos do legado: 403 (a matriz vale no back-end).
        $c->survey->forceFill(['published_at' => now()])->save();
        $this->actingAs($companyUser)->get(route('nr1.resultados'))->assertForbidden();
        $this->actingAs($companyUser)->get(route('nr1.parecer'))->assertForbidden();
    }

    public function test_every_survey_of_the_company_page_opens_the_panel_and_the_menu_follows_for_legacy_only_companies(): void
    {
        $c = $this->legacy();
        $v11 = $this->v11Campaign(true);
        $v11->survey->forceFill(['requires_publication' => true, 'published_at' => now()])->save();
        $company = $v11->company;
        $legacySame = Survey::query()->create(['company_id' => $company->id, 'survey_template_id' => $v11->template->id, 'title' => 'Antiga da mesma empresa', 'public_token' => (string) Str::uuid(), 'starts_at' => now()->subYear(), 'ends_at' => now()->subMonths(11), 'status' => 'closed']);

        // «Abrir painel NR-1» em TODAS as campanhas da empresa (V11 e antigas); o botão «Parecer e plano» saiu da lista.
        // Desde ae63e22 o atalho da ficha abre o modal de destino, que é quem lista as campanhas.
        $this->actingAs($c->owner)->get(route('admin.companies.show', $company))->assertInertia(fn (Assert $p) => $p
            ->where('nr1ShellUrls.'.$v11->survey->id, '/nr1/visao-geral?empresa='.$company->id.'&campanha='.$v11->survey->id)
            ->where('nr1ShellUrls.'.$legacySame->id, '/nr1/visao-geral?empresa='.$company->id.'&campanha='.$legacySame->id));
        $show = (string) file_get_contents(resource_path('js/Pages/Admin/Companies/Show.vue'));
        $destinations = (string) file_get_contents(resource_path('js/Components/Admin/Companies/CompanyShortcutDestinationModal.vue'));
        $this->assertStringContainsString(':nr1-shell-urls="nr1ShellUrls"', $show);
        $this->assertStringContainsString('Abrir painel NR-1', $destinations);
        $this->assertStringNotContainsString('action-plan', $show);
        $this->assertStringNotContainsString('action-plan', $destinations);

        // Empresa só com pesquisa antiga também abre o shell pelo menu.
        $this->actingAs($c->admin)->get(route('client.dashboard'))->assertInertia(fn (Assert $p) => $p->where('nr1Shell.url', '/nr1'));
    }

    public function test_a_legacy_campaign_shows_only_what_applies_without_a_way_back_to_the_old_screens(): void
    {
        $c = $this->legacy();
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];

        foreach (['visao-geral', 'campanha', 'resultados', 'plano-de-acao', 'parecer'] as $section) {
            $this->actingAs($c->owner)->get('/nr1/'.$section.'?'.http_build_query($q))->assertOk()->assertInertia(fn (Assert $p) => $p
                ->where('section.legacy.notice', 'Pesquisa no modelo anterior')
                ->missing('section.legacy.fullUrl')
                ->missing('section.overview')->where('section.kpis', []));
        }

        // Menu do legado: sem Campanha NR-1 nem Documentos; Visão geral, Resultados, Parecer, Plano de ação.
        $menu = $this->actingAs($c->owner)->get('/nr1/visao-geral?'.http_build_query($q))->viewData('page')['props']['shell']['menu'];
        $this->assertSame(['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'oportunidades'], array_column($menu, 'key'));

        // O seletor de campanha marca as antigas.
        $this->actingAs($c->owner)->get(route('nr1.visao-geral', $q))->assertInertia(fn (Assert $p) => $p
            ->where('context.surveys.0.id', $c->survey->id)->where('context.surveys.0.legacy', true));
    }

    public function test_a_user_of_another_company_never_reaches_the_legacy_panel_of_a_company_nor_without_permission(): void
    {
        $a = $this->legacy();
        $b = $this->createSurveyFixture(['title' => 'Pesquisa da outra empresa']);
        $intruder = User::factory()->companyAdmin($b->company->id)->create();
        $noPermission = User::factory()->companyUser($a->company->id)->create();

        // Passa a campanha e a empresa alheias na URL: o shell ignora e fica no que é da própria empresa.
        foreach (['visao-geral', 'campanha', 'resultados', 'parecer'] as $section) {
            $page = $this->actingAs($intruder)->get('/nr1/'.$section.'?'.http_build_query(['empresa' => $a->company->id, 'campanha' => $a->survey->id]))->assertOk();
            $props = $page->viewData('page')['props'];
            $this->assertSame($b->company->id, $props['context']['company']['id']);
            $this->assertNotSame($a->survey->id, $props['context']['survey']['id'] ?? null);
            $json = (string) json_encode($props);
            $this->assertStringNotContainsString($a->survey->title, $json);
            $this->assertStringNotContainsString($a->survey->public_token, $json);
        }

        // Sem permissão nos módulos do legado: 403 no painel e nas telas antigas.
        $a->survey->forceFill(['published_at' => now()])->save();
        $this->actingAs($noPermission)->get(route('nr1.resultados'))->assertForbidden();
        $this->actingAs($noPermission)->get(route('nr1.parecer'))->assertForbidden();
        // Empresa não abre o painel do Talents (Resultados do admin) nem o Laudo da outra empresa.
        $this->actingAs($intruder)->get(url('/admin/companies/'.$a->company->id.'/surveys/'.$a->survey->id.'/action-plan'))->assertForbidden();
        $this->actingAs($intruder)->get(url('/client/surveys/'.$a->survey->id.'/results'))->assertNotFound();
    }

    public function test_a_legacy_campaign_without_answers_opens_every_section_without_error_and_without_v11_data(): void
    {
        $f = $this->createSurveyFixture(['requires_publication' => false]);
        $owner = User::factory()->talentsOwner()->create();
        $admin = User::factory()->companyAdmin($f->company->id)->create();
        $q = ['empresa' => $f->company->id, 'campanha' => $f->survey->id];

        // Nenhuma tabela da V11 tem linha para esta campanha.
        foreach (['survey_group_results', 'psychosocial_review_rounds', 'psychosocial_documents'] as $table) {
            if (Schema::hasTable($table)) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
        }

        foreach (['visao-geral', 'campanha', 'resultados', 'parecer'] as $section) {
            $this->actingAs($owner)->get('/nr1/'.$section.'?'.http_build_query($q))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->has('section.legacy')->where('context.survey.id', $f->survey->id));
            $this->actingAs($admin)->get('/nr1/'.$section)->assertOk()
                ->assertInertia(fn (Assert $p) => $p->has('section.legacy')->where('context.survey.id', $f->survey->id));
        }
    }

    public function test_the_laudo_body_knows_no_layout(): void
    {
        $laudo = (string) file_get_contents(resource_path('js/Components/Nr1Legacy/LaudoBody.vue'));

        // O corpo não conhece layout e só muda de comportamento com a prop do shell (padrão: desligada).
        $this->assertStringNotContainsString('AdminLayout', $laudo);
        $this->assertStringContainsString('shellMode: { type: Boolean, default: false }', $laudo);
        $this->assertStringContainsString("const activeStep = ref(props.shellMode ? 'opinion' : 'results');", $laudo);
        $this->assertStringContainsString('openTechnicalReportModal,', $laudo);
        // «Plano com resultados + parecer» saiu do Parecer: o mesmo PDF abre em Plano de ação → «Ver impressão do plano».
        $this->assertStringNotContainsString('openExportPdfModal', $laudo);
        $this->assertStringNotContainsString('Plano com resultados', $laudo);
        // O subsídio PGR saiu da interface (13ca718, PRD 8): o Laudo não abre mais esse modal.
        $this->assertStringNotContainsString('openPgrSubsidyModal', $laudo);
        $this->assertStringNotContainsString('PsychosocialDocumentsAdminPanel', $laudo);
        $this->assertStringNotContainsString('MiaNr1AdminPanel', $laudo);
        $this->assertStringNotContainsString('useEditor', $laudo);
        $this->assertStringContainsString('technicalReportPublished', $laudo);
    }
}
