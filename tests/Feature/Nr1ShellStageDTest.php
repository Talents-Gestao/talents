<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ApproverOrganization;
use App\Models\Company;
use App\Models\DocumentShare;
use App\Models\Nr1Opportunity;
use App\Models\Nr1ServiceMatch;
use App\Models\PsychosocialMeasure;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Models\SurveyCampaignRegistration;
use App\Models\User;
use App\Services\Nr1\Nr1OpportunityService;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\Psychosocial\ReviewRoundService;
use App\Services\PsychosocialMeasureService;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\Support\CreatesV11Campaign;
use Tests\TestCase;

/**
 * Shell NR-1, Etapa D (V11): Documentos, Soluções Talents e Oportunidades. Só apresentação e navegação: as props vêm dos
 * controllers atuais e as ações usam as rotas atuais (com o step-up de MFA de Publicar).
 */
class Nr1ShellStageDTest extends TestCase
{
    use CreatesSurveyFixtures;
    use CreatesV11Campaign;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(PsychosocialDocumentService::DISK);
    }

    /** @return object{company: Company, survey: Survey, owner: User, admin: User} */
    private function campaign(bool $published = true): object
    {
        $c = $this->v11Campaign(true);
        $c->survey->forceFill(['requires_publication' => true, 'published_at' => $published ? now() : null, 'requires_passeg_review' => false])->save();
        // Razão social e CNPJ vêm do cadastro da empresa; elegíveis, da campanha (o cadastro técnico saiu do fluxo).
        $c->company->forceFill(['legal_name' => 'Empresa V11 Ltda', 'cnpj' => '11.222.333/0001-81'])->save();
        SurveyCampaignRegistration::query()->updateOrCreate(['survey_id' => $c->survey->id], [
            'company_id' => $c->company->id, 'eligible_count' => 48, 'eligible_source' => 'Cadastro de RH',
        ]);

        $owner = User::factory()->superAdmin()->mfaVerified()->create(['is_owner' => true]);
        app(PsychosocialMeasureService::class)->createManual($c->survey->fresh(), ['factor_label' => 'Demandas e Sobrecarga', 'evidence_basis' => PsychosocialMeasure::BASIS_QUESTIONNAIRE_INDICATION, 'measure_description' => 'Revisar tarefas.', 'responsible_text' => 'Operações', 'suggested_due_date' => now()->addDays(30)->toDateString()], $owner);

        return (object) [
            'company' => $c->company,
            'survey' => $c->survey->fresh(),
            'owner' => $owner,
            'admin' => User::factory()->companyAdmin($c->company->id)->create(),
        ];
    }

    private function publishedRound(object $c): PsychosocialReviewRound
    {
        $c->survey->forceFill(['published_at' => null])->save();
        $rounds = app(ReviewRoundService::class);
        $round = $rounds->regenerate($rounds->start($c->survey->fresh(), $c->owner), $c->owner);

        return $rounds->publish($round, $c->owner);
    }

    public function test_documents_for_talents_carry_the_round_actions_urls_and_history_and_the_company_sees_only_the_published_round(): void
    {
        $c = $this->campaign(false);
        $rounds = app(ReviewRoundService::class);
        $round = $rounds->regenerate($rounds->start($c->survey, $c->owner), $c->owner);
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.mode', 'talents')
            ->where('section.documents.round.status', 'draft')->where('section.documents.round.status_label', 'Em edição')
            ->where('section.documents.round.actions.publish', true)->where('section.documents.round.actions.regenerate', true)
            ->has('section.documents.round.versions', 2)->has('section.documents.round.history')
            ->where('section.documents.requiresPassegReview', false)
            ->where('section.documents.urls.publish', route('admin.companies.surveys.documents.publish', [$c->company->id, $c->survey->id, $round->id]))
            ->where('section.documents.urls.regenerate', route('admin.companies.surveys.documents.regenerate', [$c->company->id, $c->survey->id, $round->id]))
            ->where('section.documents.urls.start', route('admin.companies.surveys.documents.start', [$c->company->id, $c->survey->id])));

        // Empresa antes de publicar: campanha não publicada = nada (contexto vazio); com a campanha liberada mas SEM rodada publicada: round nulo.
        $this->actingAs($c->admin)->get(route('nr1.parecer'))->assertInertia(fn (Assert $p) => $p->where('context.survey', null)->missing('section.documents'));
        $c->survey->forceFill(['published_at' => now()])->save();
        $page = $this->actingAs($c->admin)->get(route('nr1.parecer'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.mode', 'company')->where('section.documents.round', null));
        $json = (string) json_encode($page->viewData('page')['props']['section']['documents']);
        foreach (['reviewers', 'pending', 'regenerate', 'publish', 'status_label'] as $leak) {
            $this->assertStringNotContainsString($leak, $json, "a empresa não recebe {$leak}");
        }

        // Publicada: a empresa vê só a rodada publicada e só os eventos permitidos (publicação, ciência, PGR).
        $c->survey->forceFill(['published_at' => null])->save();
        $published = $rounds->publish($round->fresh(), $c->owner);
        $this->actingAs($c->admin)->get(route('nr1.parecer'))->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.round.id', $published->id)->where('section.documents.round.status', 'published')->has('section.documents.round.versions', 2)
            ->where('section.documents.urls.acknowledge', route('client.surveys.documents.acknowledge', $c->survey->id)));
    }

    public function test_publish_from_the_shell_still_requires_the_recent_mfa_and_actions_return_to_the_shell(): void
    {
        $c = $this->campaign(false);
        $rounds = app(ReviewRoundService::class);
        $round = $rounds->regenerate($rounds->start($c->survey, $c->owner), $c->owner);
        $back = '/nr1/parecer?empresa='.$c->company->id.'&campanha='.$c->survey->id;
        $publish = route('admin.companies.surveys.documents.publish', [$c->company->id, $c->survey->id, $round->id]);

        // Sem verificação recente: o step-up manda para o desafio e NADA é publicado.
        $this->actingAs($c->owner)->post($publish, ['_nr1_return' => $back])->assertRedirect(route('mfa.challenge'));
        $this->assertNull($c->survey->fresh()->published_at);

        // Verificado: publica e volta para o shell (e só para caminhos /nr1; qualquer outro destino é ignorado).
        $this->actingAsMfa($c->owner)->post($publish, ['_nr1_return' => $back])->assertRedirect($back);
        $this->assertNotNull($c->survey->fresh()->published_at);

        $regenerate = route('admin.companies.surveys.documents.start', [$c->company->id, $c->survey->id]);
        foreach (['https://evil.example/x', '//evil.example', '/admin/qualquer'] as $bad) {
            $this->actingAsMfa($c->owner)->post($regenerate, ['_nr1_return' => $bad])->assertRedirect(route('nr1.parecer', ['empresa' => $c->company->id, 'campanha' => $c->survey->id]));
            DB::table('psychosocial_review_rounds')->where('survey_id', $c->survey->id)->where('status', 'draft')->delete();
        }
    }

    public function test_solutions_show_the_cards_the_locked_message_before_publication_and_only_reviewed_rules_to_the_company(): void
    {
        $c = $this->campaign(false);
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];

        // Serviços contratáveis, recomendações e pedidos: bloco do Plano de ação, logo depois das ações (#servicos-contrataveis).
        $this->actingAs($c->owner)->get(route('nr1.plano-de-acao', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.solutions.mode', 'staff')->where('section.solutions.locked', true)->where('section.solutions.recommendations', [])
            ->where('section.solutions.anchor', 'servicos-contrataveis')
            ->has('section.solutions.serviceSuggestions')->has('section.solutions.rulesUrl'));
        // «Soluções Talents» (título e os três serviços): fim da Visão geral, só para a Talents (#solucoes-talents).
        $this->actingAs($c->owner)->get(route('nr1.visao-geral', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('section.overview')
            ->where('section.solutions.anchor', 'solucoes-talents')
            ->where('section.solutions.cards.0.number', '01')->where('section.solutions.cards.0.status', 'Serviço realizado')
            ->where('section.solutions.cards.1.status', 'Sob proposta')->where('section.solutions.cards.2.title', 'Intervenção Organizacional')
            ->missing('section.solutions.recommendations')->missing('section.solutions.serviceSuggestions'));
        $this->actingAs($c->owner)->get(route('nr1.solucoes', $q))
            ->assertRedirect(route('nr1.visao-geral', $q).'#solucoes-talents');

        $c->survey->forceFill(['published_at' => now()])->save();
        $this->actingAs($c->owner)->get(route('nr1.plano-de-acao', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.solutions.locked', false)->where('section.solutions.mode', 'staff')->has('section.solutions.recommendations'));

        // Empresa: regras ainda não revisadas pela Talents não chegam (sem nada a mostrar, o bloco nem vem); depois de
        // revisadas, chegam (texto provisório).
        $before = $this->actingAs($c->admin)->get(route('nr1.plano-de-acao'))->assertOk()->viewData('page')['props']['section'];
        $this->assertNull($before['solutions']);
        Nr1ServiceMatch::query()->update(['reviewed_at' => now()]);
        $after = $this->actingAs($c->admin)->get(route('nr1.plano-de-acao'))->viewData('page')['props']['section']['solutions'];
        $this->assertSame('company', $after['mode']);
        $this->assertSame(route('client.surveys.solutions.request', [$c->survey->id, '__MATCH__']), $after['requestUrlBase']);
        $this->assertNotEmpty($after['recommendations']);
        // A empresa nunca viu os três serviços numerados: a Visão geral dela não traz «Soluções Talents».
        $overview = $this->actingAs($c->admin)->get(route('nr1.visao-geral'))->assertOk()->viewData('page')['props']['section'];
        $this->assertNull($overview['solutions']);
        $this->actingAs($c->admin)->get(route('nr1.solucoes'))->assertRedirect(route('nr1.plano-de-acao').'#servicos-contrataveis');
    }

    public function test_the_queue_is_paginated_on_the_server_keeping_filters_order_totals_and_the_company_out(): void
    {
        $c = $this->campaign();
        $now = now();
        $rows = [];
        for ($i = 0; $i < 60; $i++) {
            $rows[] = [
                'survey_id' => $c->survey->id, 'company_id' => $c->company->id, 'origin' => $i % 4 === 0 ? Nr1Opportunity::ORIGIN_TRAINING : Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION,
                'service_key' => 'avaliacao_complementar', 'status' => ['new', 'to_qualify', 'in_contact', 'won'][$i % 4 === 0 ? 0 : ($i % 3) + 1],
                'last_activity_at' => $now->copy()->subMinutes($i), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('nr1_opportunities')->insert($rows);
        $total = Nr1Opportunity::query()->count();
        $section = fn (array $q = []) => $this->actingAs($c->owner)->get(route('nr1.oportunidades', $q))->viewData('page')['props']['section']['opportunities'];

        // 25 por página; KPIs e totais sobre a fila inteira, não sobre a página.
        $page1 = $section();
        $this->assertCount(25, $page1['queue']);
        $this->assertSame(['page' => 1, 'lastPage' => (int) ceil($total / 25), 'total' => $total, 'perPage' => 25, 'from' => 1, 'to' => 25], $page1['pagination']);
        $this->assertSame($total, $page1['counters']['identified']);
        $this->assertSame($total, array_sum($page1['stageCounts']));

        // Páginas não repetem nem perdem cartões e respeitam a mesma ordenação (ativas antes de ganhas/perdidas).
        $ids = [];
        foreach (range(1, $page1['pagination']['lastPage']) as $n) {
            $ids = array_merge($ids, array_column($section(['pagina' => $n])['queue'], 'id'));
        }
        $this->assertCount($total, array_unique($ids));
        $statuses = array_column(array_merge(...array_map(fn ($n) => $section(['pagina' => $n])['queue'], range(1, $page1['pagination']['lastPage']))), 'status');
        $firstWon = array_search('won', $statuses, true);
        $this->assertNotContains('in_contact', array_slice($statuses, $firstWon));

        // Filtros valem para o total e para as páginas; o quadro continua com o total por estágio (só pela origem).
        $filtered = $section(['status' => 'in_contact', 'origin' => Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION]);
        $expected = Nr1Opportunity::query()->where('status', 'in_contact')->where('origin', Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION)->count();
        $this->assertSame($expected, $filtered['pagination']['total']);
        $this->assertEquals(['status' => 'in_contact', 'origin' => Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION], $filtered['filters']);
        $this->assertSame($total, $filtered['counters']['identified']);
        $this->assertSame(Nr1Opportunity::query()->where('origin', Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION)->count(), array_sum($filtered['stageCounts']));
        foreach ($filtered['queue'] as $row) {
            $this->assertSame('in_contact', $row['status']);
        }

        // Página além do fim vem vazia; valores inválidos são recusados; a Empresa continua fora.
        $this->assertSame([], $section(['pagina' => 99])['queue']);
        $this->actingAs($c->owner)->get(route('nr1.oportunidades', ['pagina' => 0]))->assertSessionHasErrors('pagina');
        $this->actingAs($c->admin)->get(route('nr1.oportunidades', ['pagina' => 1]))->assertForbidden();
    }

    public function test_admin_talents_without_grants_sees_the_solutions_and_the_company_follows_its_permissions(): void
    {
        $c = $this->campaign();
        $talents = User::factory()->superAdmin()->create(['is_owner' => false]);

        // Admin Talents (sem methodology:view nem grant algum): «Soluções Talents» na Visão geral.
        $this->assertTrue(Nr1Shell::canSeeSolutions($talents));
        $query = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];
        $this->actingAs($talents)->get(route('nr1.solucoes', $query))->assertRedirect(route('nr1.visao-geral', $query).'#solucoes-talents');
        $this->actingAs($talents)->get(route('nr1.plano-de-acao', $query))->assertOk()->assertInertia(fn (Assert $p) => $p->has('section.plan'));

        // Usuário da empresa sem Pesquisas: sem o bloco de Soluções.
        $this->assertFalse(Nr1Shell::canSeeSolutions(User::factory()->companyUser($c->company->id)->create()));
    }

    public function test_the_commercial_queue_has_counters_filters_transitions_and_urls_and_the_company_never_reaches_it(): void
    {
        $c = $this->campaign();
        $opportunities = app(Nr1OpportunityService::class);
        $first = $opportunities->requestTraining($c->survey, $c->admin, 'presencial', 'time');
        $second = $opportunities->requestTraining($c->survey, $c->admin, 'presencial', 'lideres');
        $opportunities->assume($first, $c->owner);
        $opportunities->changeStatus($first->fresh(), $c->owner, Nr1Opportunity::STATUS_IN_CONTACT, 'Contato feito.');

        $this->actingAs($c->owner)->get(route('nr1.oportunidades'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.opportunities.counters.identified', 2)->where('section.opportunities.counters.in_contact', 1)->where('section.opportunities.counters.to_qualify', 1)
            ->has('section.opportunities.queue', 2)->where('section.opportunities.canWork', true)
            ->has('section.opportunities.stages', 6)
            ->where('section.opportunities.queue.0.urls.assume', fn ($url) => str_contains($url, '/oportunidades-nr1/fila/')));

        // Filtro por estágio usa o filtro do controller atual.
        $this->actingAs($c->owner)->get(route('nr1.oportunidades', ['status' => 'in_contact']))->assertInertia(fn (Assert $p) => $p
            ->has('section.opportunities.queue', 1)->where('section.opportunities.queue.0.id', $first->id)->where('section.opportunities.filters.status', 'in_contact'));

        // Transições permitidas por estágio (as do serviço atual).
        $row = collect($this->actingAs($c->owner)->get(route('nr1.oportunidades'))->viewData('page')['props']['section']['opportunities']['queue'])->firstWhere('id', $second->id);
        $this->assertSame(['to_qualify', 'in_contact', 'lost'], array_column($row['transitions'], 'value'));

        // Empresa nunca vê esta área; todo Admin Talents (sem grant) vê e trabalha a fila.
        $this->actingAs($c->admin)->get(route('nr1.oportunidades'))->assertForbidden();
        $viewer = User::factory()->superAdmin()->create(['is_owner' => false]);
        $this->actingAs($viewer)->get(route('nr1.oportunidades'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('section.opportunities.canWork', true));
        $json = (string) json_encode($this->actingAs($viewer)->get(route('nr1.oportunidades'))->viewData('page')['props']['section']['opportunities']);
        $this->assertStringNotContainsString('session_token', $json);

        // Mudar o estágio pelo shell usa a rota atual e volta para o shell.
        $this->actingAs($c->owner)->post(route('admin.nr1-opportunities.status', $second->id), ['status' => 'in_contact', 'note' => 'Primeiro contato', '_nr1_return' => '/nr1/oportunidades'])->assertRedirect();
        $this->assertSame('in_contact', $second->fresh()->status);
    }

    public function test_the_default_campaign_for_the_company_is_the_most_recent_published_one_and_never_leaks_an_unpublished_one(): void
    {
        $c = $this->campaign();
        $c->survey->forceFill(['starts_at' => now()->subMonths(2)])->save();
        $newer = Survey::query()->create([
            'company_id' => $c->company->id, 'survey_template_id' => $c->survey->survey_template_id, 'title' => 'Campanha mais nova SIGILOSA', 'public_token' => (string) Str::uuid(),
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'status' => 'active', 'method_version_id' => $c->survey->method_version_id,
            'requires_publication' => true, 'published_at' => null,
        ]);

        // Empresa: a mais nova NÃO publicada nunca é o padrão, nem aparece no seletor, nem por ?campanha=.
        foreach ([[], ['campanha' => $newer->id]] as $query) {
            $page = $this->actingAs($c->admin)->get(route('nr1.visao-geral', $query))->assertOk();
            $props = $page->viewData('page')['props'];
            $this->assertSame($c->survey->id, $props['context']['survey']['id']);
            $this->assertCount(1, $props['context']['surveys']);
            $this->assertStringNotContainsString('SIGILOSA', (string) json_encode($props));
        }

        // Talents: a mais recente por início de coleta.
        $this->actingAs($c->owner)->get(route('nr1.visao-geral', ['empresa' => $c->company->id]))->assertInertia(fn (Assert $p) => $p->where('context.survey.id', $newer->id));
    }

    public function test_the_old_screens_and_routes_keep_working_for_the_v11_campaign(): void
    {
        $c = $this->campaign();
        $this->publishedRound($c);
        $c->survey->forceFill(['published_at' => now()])->save();

        // As antigas Centrais de documentos (Talents e empresa) saíram: as URLs levam ao «Parecer» da campanha.
        $this->actingAs($c->owner)->get(route('admin.companies.surveys.documents.index', [$c->company->id, $c->survey->id]))
            ->assertRedirect(route('nr1.parecer', ['empresa' => $c->company->id, 'campanha' => $c->survey->id]));
        $this->actingAs($c->admin)->get(route('client.surveys.documents.index', $c->survey->id))
            ->assertRedirect(route('nr1.parecer', ['campanha' => $c->survey->id]));
        $this->assertFileDoesNotExist(resource_path('js/Pages/Admin/Documents/Central.vue'));
        $this->assertFileDoesNotExist(resource_path('js/Pages/Client/Surveys/Documents.vue'));
        $this->actingAs($c->admin)->get(route('client.surveys.solutions', $c->survey->id))
            ->assertRedirect(route('nr1.plano-de-acao', ['campanha' => $c->survey->id]).'#servicos-contrataveis');
        $this->assertFileDoesNotExist(resource_path('js/Pages/Client/Surveys/Solutions.vue'));
        $this->actingAs($c->owner)->get(route('admin.nr1-opportunities.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Nr1Opportunities/Index'));
    }

    /* ----- Revisão da PASSEG no «Parecer» ----- */

    private function reviewer(string $name, bool $organizationActive = true, array $state = []): User
    {
        $organization = ApproverOrganization::query()->create(['name' => 'Org '.$name, 'is_active' => $organizationActive]);

        return User::factory()->externalReviewer($organization->id)->create(['name' => $name] + $state);
    }

    public function test_the_parecer_lists_only_eligible_reviewers_with_the_mfa_status_and_the_send_url(): void
    {
        $c = $this->campaign(false);
        $c->survey->forceFill(['requires_passeg_review' => true])->save();
        $rounds = app(ReviewRoundService::class);
        $round = $rounds->regenerate($rounds->start($c->survey->fresh(), $c->owner), $c->owner);

        $this->reviewer('Ana Apta');
        $organization = ApproverOrganization::query()->create(['name' => 'PASSEG', 'is_active' => true]);
        User::factory()->externalReviewer($organization->id)->mfaVerified()->create(['name' => 'Bruno Com MFA']);
        $this->reviewer('Carla Inativa', state: ['is_active' => false]);
        $this->reviewer('Davi Sem Senha', state: ['password_set_at' => null]);
        $this->reviewer('Eva Org Inativa', organizationActive: false);
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.requiresPassegReview', true)
            ->where('section.documents.round.actions.send', true)
            ->where('section.documents.round.actions.publish', false)
            ->where('section.documents.round.shares', [])
            ->where('section.documents.round.change_request', null)
            ->where('section.documents.urls.send', route('admin.companies.surveys.documents.send', [$c->company->id, $c->survey->id, $round->id]))
            ->where('section.documents.urls.reviewers', route('admin.external-reviewers.index'))
            ->where('section.documents.canManageReviewers', true)
            ->has('section.documents.reviewers', 2)
            ->where('section.documents.reviewers.0.name', 'Ana Apta')
            ->where('section.documents.reviewers.0.organization', 'Org Ana Apta')
            ->where('section.documents.reviewers.0.mfa_active', false)
            ->where('section.documents.reviewers.1.name', 'Bruno Com MFA')
            ->where('section.documents.reviewers.1.mfa_active', true));

        // Sem revisores aptos: a lista vem vazia (a tela mostra o link para Revisores externos).
        User::query()->where('role', UserRole::ExternalReviewer)->update(['is_active' => false]);
        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p->has('section.documents.reviewers', 0));
    }

    public function test_talents_turns_the_passeg_review_on_from_the_parecer_and_publish_waits_for_the_approval(): void
    {
        $c = $this->campaign(false);
        $rounds = app(ReviewRoundService::class);
        $rounds->regenerate($rounds->start($c->survey, $c->owner), $c->owner);
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];
        $back = '/nr1/parecer?'.http_build_query($q);

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.requiresPassegReview', false)
            ->where('section.documents.canChangeReviewRequirement', true)
            ->where('section.documents.round.actions.send', false)
            ->where('section.documents.round.actions.publish', true));

        $this->actingAs($c->owner)->post(route('admin.companies.surveys.documents.review-requirement', [$c->company->id, $c->survey->id]), ['requires_passeg_review' => true, '_nr1_return' => $back])
            ->assertRedirect($back)->assertSessionHas('success');
        $this->assertTrue((bool) $c->survey->fresh()->requires_passeg_review);

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.requiresPassegReview', true)
            ->where('section.documents.round.actions.send', true)
            ->where('section.documents.round.actions.publish', false));

        // «Dispensar» continua funcionando (mesma rota).
        $this->actingAs($c->owner)->post(route('admin.companies.surveys.documents.review-requirement', [$c->company->id, $c->survey->id]), ['requires_passeg_review' => false, '_nr1_return' => $back]);
        $this->assertFalse((bool) $c->survey->fresh()->requires_passeg_review);
    }

    public function test_send_validates_the_days_and_the_full_cycle_reaches_the_reviewer_and_enables_publish(): void
    {
        config(['nr1.external_review.mfa_required' => true]);
        $c = $this->campaign(false);
        $c->survey->forceFill(['requires_passeg_review' => true])->save();
        $rounds = app(ReviewRoundService::class);
        $round = $rounds->regenerate($rounds->start($c->survey->fresh(), $c->owner), $c->owner);
        $organization = ApproverOrganization::query()->create(['name' => 'PASSEG', 'is_active' => true]);
        $reviewer = User::factory()->externalReviewer($organization->id)->mfaVerified()->create(['name' => 'Revisora PASSEG']);
        $q = ['empresa' => $c->company->id, 'campanha' => $c->survey->id];
        $back = '/nr1/parecer?'.http_build_query($q);
        $send = route('admin.companies.surveys.documents.send', [$c->company->id, $c->survey->id, $round->id]);

        // Dias de acesso: 1 a 90; revisor obrigatório. Nada é enviado com dado inválido.
        foreach ([0, 91, 'trinta'] as $days) {
            $this->actingAs($c->owner)->from($back)->post($send, ['reviewer_id' => $reviewer->id, 'share_days' => $days, '_nr1_return' => $back])->assertSessionHasErrors('share_days');
        }
        $this->actingAs($c->owner)->from($back)->post($send, ['share_days' => 30, '_nr1_return' => $back])->assertSessionHasErrors('reviewer_id');
        $this->assertSame(PsychosocialReviewRound::STATUS_DRAFT, $round->fresh()->status);
        $this->assertSame(0, DocumentShare::query()->count());

        // Envio válido: a rodada vai para «Em revisão PASSEG» e o Parecer mostra a quem, quando e até quando.
        $this->actingAs($c->owner)->post($send, ['reviewer_id' => $reviewer->id, 'share_days' => 15, '_nr1_return' => $back])->assertRedirect($back)->assertSessionHas('success');
        $this->assertSame(PsychosocialReviewRound::STATUS_IN_REVIEW, $round->fresh()->status);
        $this->assertSame(2, DocumentShare::query()->where('reviewer_id', $reviewer->id)->count());
        $this->assertTrue(DocumentShare::query()->first()->expires_at->between(now()->addDays(15)->subMinute(), now()->addDays(15)->addMinute()));

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.round.status', 'in_review')
            ->where('section.documents.round.actions.send', false)
            ->where('section.documents.round.actions.publish', false)
            ->has('section.documents.round.shares', 1)
            ->where('section.documents.round.shares.0.reviewer', 'Revisora PASSEG')
            ->where('section.documents.round.shares.0.organization', 'PASSEG')
            ->where('section.documents.round.shares.0.expires_at', now()->addDays(15)->format('d/m/Y H:i'))
            ->where('section.documents.round.shares.0.active', true));

        // A empresa continua sem nada da rodada em revisão.
        $page = $this->actingAs($c->admin)->get(route('nr1.parecer'));
        $this->assertStringNotContainsString('Revisora PASSEG', (string) json_encode($page->viewData('page')['props'] ?? []));

        // Revisor (com MFA): vê os documentos em /revisao, pede alteração e a Talents vê o texto.
        $this->actingAsMfa($reviewer)->get(route('external-review.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('shares', 2));
        $technical = $round->fresh()->technical_version_id;
        $this->actingAsMfa($reviewer)->post(route('external-review.request-changes', $technical), ['body' => 'Ajustar a descrição das medidas do setor.'])->assertSessionHas('success');

        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.round.status', 'changes_requested')
            ->where('section.documents.round.change_request.text', 'Ajustar a descrição das medidas do setor.')
            ->where('section.documents.round.change_request.by', 'Revisora PASSEG')
            ->where('section.documents.round.needs_regeneration', true)
            ->where('section.documents.round.actions.send', true));

        // Reenviar sem gerar novas versões é recusado pela regra de sempre; depois de gerar, o reenvio vale.
        $this->actingAs($c->owner)->post($send, ['reviewer_id' => $reviewer->id, 'share_days' => 30, '_nr1_return' => $back])->assertSessionHas('error');
        $rounds->regenerate($round->fresh(), $c->owner);
        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p->where('section.documents.round.needs_regeneration', false));
        $this->actingAs($c->owner)->post($send, ['reviewer_id' => $reviewer->id, 'share_days' => 30, '_nr1_return' => $back])->assertSessionHas('success');

        // Aprovação em /revisao libera «Publicar», que continua pedindo o MFA recente.
        $this->actingAsMfa($reviewer)->post(route('external-review.approve', $round->fresh()->technical_version_id))->assertSessionHas('success');
        $this->actingAs($c->owner)->get(route('nr1.parecer', $q))->assertInertia(fn (Assert $p) => $p
            ->where('section.documents.round.status', 'approved')
            ->where('section.documents.round.approved_by', 'Revisora PASSEG')
            ->where('section.documents.round.actions.publish', true));

        // A sessão dos testes é compartilhada: sem limpar, a verificação recente do revisor valeria para a Talents.
        $this->flushSession();
        $publish = route('admin.companies.surveys.documents.publish', [$c->company->id, $c->survey->id, $round->id]);
        $this->actingAs($c->owner)->post($publish, ['_nr1_return' => $back])->assertRedirect(route('mfa.challenge'));
        $this->assertSame(PsychosocialReviewRound::STATUS_APPROVED, $round->fresh()->status);
        $this->actingAsMfa($c->owner)->post($publish, ['_nr1_return' => $back])->assertRedirect($back);
        $this->assertSame(PsychosocialReviewRound::STATUS_PUBLISHED, $round->fresh()->status);
    }
}
