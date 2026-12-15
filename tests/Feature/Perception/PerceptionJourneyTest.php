<?php

namespace Tests\Feature\Perception;

use App\Models\Company;
use App\Models\Department;
use App\Models\PerceptionOwnerLink;
use App\Models\PerceptionOwnerResponse;
use App\Models\Survey;
use App\Models\SurveyAudienceLink;
use App\Models\SurveyResponse;
use App\Models\SurveyResult;
use App\Models\User;
use App\Support\Nr1GroupPrivacy;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionJourney;
use App\Support\Perception\PerceptionOwnerLinks;
use App\Support\Perception\PerceptionOwnerResponses;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Jornada por link da empresa (PRD 7.14): vídeo → 7 perguntas → pesquisa NR-1 da campanha ativa, para o empresário
 * (link próprio) e para o colaborador (link anônimo), nas duas marcas. Textos de teste só aqui; nenhum dado real.
 */
class PerceptionJourneyTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    private const DIMENSIONS = [
        'demandas_sobrecarga',
        'autonomia_organizacao',
        'lideranca_gestao',
        'seguranca_psicologica',
        'relacionamentos_clima',
        'esgotamento_saude_emocional',
        'percepcao_organizacional',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // O fluxo do colaborador não depende dos textos provisórios do config: os testes usam textos próprios.
        config([
            'perception.employee.intro' => 'Enunciado de teste',
            'perception.employee.questions' => array_map(
                fn (string $dimension) => ['dimension' => $dimension, 'text' => 'Pergunta de teste'],
                self::DIMENSIONS,
            ),
        ]);
    }

    /** @return array{answers: array<string, int>} */
    private function sevenAnswers(int $value = 2): array
    {
        return ['answers' => array_fill_keys(self::DIMENSIONS, $value)];
    }

    private function ownerToken(Company $company): string
    {
        $admin = User::factory()->companyAdmin($company->id)->create();

        return app(PerceptionOwnerLinks::class)->release($company, $admin)->token_encrypted;
    }

    private function employeeToken(Company $company): string
    {
        $admin = User::factory()->companyAdmin($company->id)->create();

        return app(PerceptionEmployeeLinks::class)->release($company, $admin)->token_encrypted;
    }

    private function surveyAnswer(object $fx, int $value = 4): array
    {
        return ['answers' => [$fx->question->id => $value]];
    }

    /** Token do link «Gestão» que a jornada criou para a campanha. */
    private function managementToken(Survey $survey): string
    {
        return SurveyAudienceLink::query()
            ->where('survey_id', $survey->id)
            ->where('audience', SurveyAudienceLink::AUDIENCE_MANAGEMENT)
            ->firstOrFail()->token;
    }

    // ---- Sequência completa do empresário, nas duas marcas -----------------------------------------------------------

    public function test_owner_runs_the_whole_sequence_in_both_brands(): void
    {
        $fx = $this->createSurveyFixture();
        $talentsToken = $this->ownerToken($fx->company);
        [$passegToken, $passegFx] = $this->inPasseg(function () {
            $fx = $this->createSurveyFixture();

            return [$this->ownerToken($fx->company), $fx];
        });

        foreach ([
            ['talents', '', $talentsToken, $fx],
            ['passeg', '/passeg', $passegToken, $passegFx],
        ] as [$tenant, $prefix, $token, $campaign]) {
            // 1) Vídeo e 7 perguntas.
            $this->get("{$prefix}/boas-vindas/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Perception/Owner')
                ->where('tenant.key', $tenant)
                ->where('answered', false)
                ->where('company.name', 'Empresa Fixture')
                ->has('flow.questions', 7)
                ->has('flow.video.src')
                ->where('flow.submit_url', fn ($url) => str_ends_with($url, "{$prefix}/boas-vindas/{$token}")));

            $this->post("{$prefix}/boas-vindas/{$token}", $this->sevenAnswers())->assertSessionHasNoErrors()->assertRedirect();

            // 2) Segue direto para a pesquisa NR-1 da campanha (rota pública existente).
            $page = $this->get("{$prefix}/boas-vindas/{$token}")->assertOk();
            $surveyUrl = $page->viewData('page')['props']['survey_url'];
            $this->assertStringContainsString("{$prefix}/pesquisa/", $surveyUrl);
            $gestao = basename($surveyUrl);
            $this->assertSame(
                $gestao,
                $tenant === 'passeg' ? $this->inPasseg(fn () => $this->managementToken($campaign->survey)) : $this->managementToken($campaign->survey),
            );

            $this->get($surveyUrl)->assertOk()->assertInertia(fn (Assert $p) => $p
                ->component('Survey/Take')->where('tenant.key', $tenant)->where('audience', 'gestao')->where('audienceLabel', 'Gestão'));
            $this->post("{$prefix}/pesquisa/{$gestao}", $this->surveyAnswer($campaign))->assertRedirect();

            // 3) Agradecimento da própria pesquisa.
            $this->get("{$prefix}/pesquisa/{$gestao}/obrigado")->assertOk()->assertInertia(fn (Assert $p) => $p->component('Survey/ThankYou'));
        }

        $this->assertSame(2, PerceptionOwnerResponse::withoutTenantScope()->count());
        $this->assertSame(2, SurveyResponse::withoutTenantScope()->where('audience', 'gestao')->count());
    }

    public function test_owner_answers_are_company_level_without_a_user(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->ownerToken($fx->company);
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers(3))->assertSessionHasNoErrors();

        $columns = Schema::getColumnListing('perception_owner_responses');
        $this->assertNotContains('user_id', $columns);
        $this->assertSame([], array_values(array_filter($columns, fn ($c) => str_contains($c, 'ip') || str_contains($c, 'agent') || str_contains($c, 'session'))));

        $row = PerceptionOwnerResponse::query()->firstOrFail();
        $this->assertSame($fx->company->id, $row->company_id);
        $this->assertSame(now()->format('Y-m'), $row->completed_month);
        $this->assertCount(7, $row->answers);
    }

    // ---- Uma conclusão por empresa e mês ---------------------------------------------------------------------------

    public function test_only_one_completion_per_company_and_month_and_the_second_goes_straight_to_the_survey(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->ownerToken($fx->company);

        $this->post("/boas-vindas/{$token}", $this->sevenAnswers(1))->assertSessionHasNoErrors();
        // Segunda tentativa (outra aba): nada novo é gravado e a página mostra que a etapa já foi respondida.
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers(4))->assertSessionHasNoErrors();

        $this->assertSame(1, PerceptionOwnerResponse::query()->count());
        $this->assertSame(1, collect(PerceptionOwnerResponse::query()->firstOrFail()->answers)->first()['value']);

        $this->get("/boas-vindas/{$token}")->assertInertia(fn (Assert $page) => $page
            ->component('Perception/Owner')
            ->where('answered', true)
            ->where('already', true)
            ->where('flow', null)
            ->where('survey_url', fn ($url) => is_string($url) && str_contains($url, '/pesquisa/')));
        // O aviso da corrida vale uma vez só.
        $this->get("/boas-vindas/{$token}")->assertInertia(fn (Assert $page) => $page->where('already', false)->where('answered', true));

        // No mês seguinte a empresa pode concluir de novo.
        Carbon::setTestNow(now()->addMonthNoOverflow()->startOfMonth()->addDay());
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers(3))->assertSessionHasNoErrors();
        $this->assertSame(2, PerceptionOwnerResponse::query()->count());
        Carbon::setTestNow();
    }

    public function test_the_database_itself_refuses_a_second_completion_in_the_same_month(): void
    {
        $company = Company::query()->create(['name' => 'Empresa Alfa', 'is_active' => true]);
        $answers = app(PerceptionOwnerResponses::class);
        $normalized = array_map(fn ($d) => ['dimension' => $d, 'value' => 2], self::DIMENSIONS);

        $this->assertSame(PerceptionOwnerResponses::CREATED, $answers->record($company, $normalized, true));
        $this->assertSame(PerceptionOwnerResponses::ALREADY, $answers->record($company, $normalized, true));

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('perception_owner_responses')->insert(['tenant_key' => 'talents', 'company_id' => $company->id, 'answers' => '[]', 'video_completed' => false, 'completed_month' => now()->format('Y-m')]);
    }

    public function test_modal_and_link_count_once_per_company_and_month(): void
    {
        $company = Company::query()->create(['name' => 'Empresa Alfa', 'is_active' => true]);
        $admin = User::factory()->companyAdmin($company->id)->create();
        $token = $this->ownerToken($company);

        // Modal do primeiro login (por usuário) e link (por empresa), no mesmo mês: o empresário conta uma vez.
        $this->actingAs($admin)->post(route('welcome.store'), $this->sevenAnswers())->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('perception_onboarding_responses')->count());
        $this->assertSame(1, DB::table('perception_owner_responses')->count());
        $this->assertSame(1, app(PerceptionOwnerResponses::class)->monthsAnswered($company));
    }

    // ---- Validação, link inválido, desativado, outro inquilino --------------------------------------------------

    public function test_answers_outside_the_scale_are_rejected_and_nothing_is_saved(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->ownerToken($fx->company);

        foreach ([5, 0, 'a'] as $bad) {
            $payload = $this->sevenAnswers();
            $payload['answers']['lideranca_gestao'] = $bad;
            $this->from("/boas-vindas/{$token}")->post("/boas-vindas/{$token}", $payload)->assertSessionHasErrors('answers.lideranca_gestao');
        }
        $missing = $this->sevenAnswers();
        unset($missing['answers']['lideranca_gestao']);
        $this->post("/boas-vindas/{$token}", $missing)->assertSessionHasErrors('answers');
        $extra = $this->sevenAnswers();
        $extra['answers']['outra'] = 1;
        $this->post("/boas-vindas/{$token}", $extra)->assertSessionHasErrors('answers');

        $this->assertSame(0, PerceptionOwnerResponse::query()->count());
    }

    public function test_invalid_deactivated_regenerated_and_foreign_tenant_links_are_404(): void
    {
        $fx = $this->createSurveyFixture();
        $links = app(PerceptionOwnerLinks::class);
        $token = $this->ownerToken($fx->company);

        $this->get('/boas-vindas/token-que-nao-existe')->assertNotFound();
        $this->post('/boas-vindas/token-que-nao-existe', $this->sevenAnswers())->assertNotFound();

        // Token da Talents sob o prefixo da PASSEG (e o contrário): 404.
        $this->get("/passeg/boas-vindas/{$token}")->assertNotFound();
        $passegToken = $this->inPasseg(fn () => $this->ownerToken($this->createSurveyFixture()->company));
        $this->get("/boas-vindas/{$passegToken}")->assertNotFound();
        $this->get("/passeg/boas-vindas/{$passegToken}")->assertOk();

        // Desativado: 404 na página e no envio, e nada é gravado.
        $link = PerceptionOwnerLink::query()->firstOrFail();
        $links->deactivate($link);
        $this->get("/boas-vindas/{$token}")->assertNotFound();
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertNotFound();
        $this->assertSame(0, PerceptionOwnerResponse::query()->count());

        // Gerar novo reativa com outro token; o antigo continua 404.
        $links->regenerate($link);
        $new = $link->fresh()->token_encrypted;
        $this->assertNotSame($token, $new);
        $this->get("/boas-vindas/{$token}")->assertNotFound();
        $this->get("/boas-vindas/{$new}")->assertOk();

        // Empresa inativa derruba o link.
        $fx->company->update(['is_active' => false]);
        $this->get("/boas-vindas/{$new}")->assertNotFound();
    }

    public function test_the_page_exposes_only_the_company_name_and_the_brand(): void
    {
        $fx = $this->createSurveyFixture();
        $fx->company->update(['cnpj' => '11.111.111/0001-11']);
        $token = $this->ownerToken($fx->company);

        $response = $this->get("/boas-vindas/{$token}")->assertOk();
        $props = $response->viewData('page')['props'];
        $this->assertSame(['name' => 'Empresa Fixture'], $props['company']);
        $json = json_encode($props);
        $this->assertStringNotContainsString('11.111.111', $json);
        $this->assertStringNotContainsString((string) $fx->company->complaints_public_token, $json);
    }

    public function test_the_public_owner_post_is_throttled(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->ownerToken($fx->company);
        config(['public_rate_limits.perception_store_per_minute' => 2]);

        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertRedirect();
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertRedirect();
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertStatus(429);
    }

    public function test_provisional_owner_texts_show_the_waiting_page_and_refuse_the_post(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->ownerToken($fx->company);
        config(['perception.owner.intro' => '[TEXTO PROVISÓRIO] Enunciado']);

        $this->get("/boas-vindas/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Perception/Preparing')->missing('flow')->missing('survey_url'));
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertNotFound();
        $this->assertSame(0, PerceptionOwnerResponse::query()->count());
    }

    // ---- Campanha ativa ---------------------------------------------------------------------------------------------

    public function test_without_an_active_campaign_the_owner_ends_at_the_seven_questions(): void
    {
        $company = Company::query()->create(['name' => 'Empresa Sem Campanha', 'is_active' => true]);
        $token = $this->ownerToken($company);

        $this->get("/boas-vindas/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('survey_url', null)->has('flow'));
        $this->post("/boas-vindas/{$token}", $this->sevenAnswers())->assertSessionHasNoErrors();
        $this->get("/boas-vindas/{$token}")->assertInertia(fn (Assert $page) => $page->where('answered', true)->where('survey_url', null));

        // Campanha encerrada, rascunho, fora da janela ou só por convite também não contam.
        foreach ([['status' => 'closed'], ['status' => 'draft'], ['ends_at' => now()->subDay()], ['starts_at' => now()->addDay()], ['uses_invitations' => true]] as $override) {
            $this->createSurveyFixtureFor($company, $override);
        }
        $this->assertNull(app(PerceptionJourney::class)->activeSurvey($company));
        $this->assertSame(0, SurveyAudienceLink::query()->count(), 'Sem campanha, nenhum link «Gestão» é criado.');
    }

    public function test_with_two_active_campaigns_the_most_recent_one_is_used(): void
    {
        $fx = $this->createSurveyFixture(['title' => 'Antiga']);
        $newer = $this->createSurveyFixtureFor($fx->company, ['title' => 'Nova']);
        $token = $this->ownerToken($fx->company);

        $journey = app(PerceptionJourney::class);
        $this->assertSame($newer->id, $journey->activeSurvey($fx->company)->id);
        $this->assertSame(2, $journey->activeCount($fx->company));

        $url = $this->get("/boas-vindas/{$token}")->viewData('page')['props']['survey_url'];
        $this->assertStringEndsWith($this->managementToken($newer), $url);
        $this->assertSame(1, SurveyAudienceLink::query()->count(), 'Só a campanha usada ganha o link «Gestão».');

        $summary = app(PerceptionOwnerLinks::class)->summary($fx->company);
        $this->assertSame(['title' => 'Nova', 'active_count' => 2], $summary['campaign']);
    }

    public function test_campaign_with_separate_audiences_keeps_its_rules_and_the_owner_uses_management(): void
    {
        $fx = $this->createSurveyFixture();
        $team = SurveyAudienceLink::query()->create(['survey_id' => $fx->survey->id, 'audience' => 'time', 'token' => Str::random(40), 'enabled' => true]);
        SurveyAudienceLink::query()->create(['survey_id' => $fx->survey->id, 'audience' => 'lideres', 'token' => Str::random(40), 'enabled' => true]);
        $ownerToken = $this->ownerToken($fx->company);
        $employeeToken = $this->employeeToken($fx->company);

        // Empresário: link «Gestão»; colaborador: link «Time». O link geral continua recusado e «Gestão» não vira público de NR-1.
        $ownerUrl = $this->get("/boas-vindas/{$ownerToken}")->viewData('page')['props']['survey_url'];
        $this->assertStringEndsWith($this->managementToken($fx->survey), $ownerUrl);
        $employeeUrl = $this->get("/colaboradores/{$employeeToken}")->viewData('page')['props']['survey_url'];
        $this->assertStringEndsWith($team->token, $employeeUrl);

        $this->get(route('survey.public', $fx->survey->public_token))->assertNotFound();
        $this->assertSame(['lideres', 'time'], $fx->survey->audienceLinks()->orderBy('audience')->pluck('audience')->all());
        $this->assertSame(['time', 'lideres'], SurveyAudienceLink::AUDIENCES);

        // Time desligado: o colaborador termina nas 7 perguntas (sem erro técnico).
        $team->update(['enabled' => false]);
        $this->get("/colaboradores/{$employeeToken}")->assertInertia(fn (Assert $page) => $page->where('survey_url', null)->has('flow'));
    }

    // ---- Empresário fora das médias por setor ---------------------------------------------------------------------

    public function test_owner_response_counts_in_the_total_but_never_in_a_sector(): void
    {
        $fx = $this->createSurveyFixture();
        $sector = Department::query()->create(['company_id' => $fx->company->id, 'name' => 'Operação']);
        Department::query()->create(['company_id' => $fx->company->id, 'name' => 'Vendas']);
        $ownerToken = $this->ownerToken($fx->company);
        $this->post("/boas-vindas/{$ownerToken}", $this->sevenAnswers())->assertSessionHasNoErrors();
        $gestaoUrl = $this->get("/boas-vindas/{$ownerToken}")->viewData('page')['props']['survey_url'];
        $gestao = basename($gestaoUrl);

        // Cinco colaboradores no setor, pelo link geral (que segue valendo com o link «Gestão» existindo).
        for ($i = 0; $i < 5; $i++) {
            $this->flushSession(); // cada colaborador é um navegador novo (o marcador de «já enviei» é da sessão)
            $this->post(route('survey.public.submit', $fx->survey->public_token), $this->surveyAnswer($fx, 2) + ['department_id' => $sector->id])->assertRedirect();
        }
        // Sem setor, o colaborador é recusado; o empresário entra sem escolher setor mesmo com a empresa tendo setores.
        $this->flushSession();
        $this->post(route('survey.public.submit', $fx->survey->public_token), $this->surveyAnswer($fx, 2))->assertSessionHasErrors('department_id');
        $this->flushSession();
        $this->post(route('survey.public.submit', $gestao), $this->surveyAnswer($fx, 5) + ['department_id' => $sector->id])->assertRedirect();

        $owner = SurveyResponse::query()->where('audience', 'gestao')->firstOrFail();
        $this->assertNull($owner->department_id, 'Mesmo que o setor venha no corpo, o empresário fica sem setor.');

        $overall = SurveyResult::query()->where('survey_id', $fx->survey->id)->whereNull('department_id')->whereNull('survey_template_section_id')->firstOrFail();
        $this->assertSame(6, (int) $overall->respondent_count, 'Total geral e participação incluem o empresário.');
        $sectorRow = SurveyResult::query()->where('survey_id', $fx->survey->id)->where('department_id', $sector->id)->whereNull('survey_template_section_id')->firstOrFail();
        $this->assertSame(5, (int) $sectorRow->respondent_count, 'O setor só soma colaboradores.');
        $this->assertEqualsWithDelta(2.0, (float) $sectorRow->average_score, 0.001, 'A nota do empresário (5) não entra na média do setor.');
        $this->assertSame(1, SurveyResult::query()->where('survey_id', $fx->survey->id)->whereNotNull('department_id')->whereNull('survey_template_section_id')->count());
    }

    public function test_owner_response_does_not_lift_a_small_sector_over_the_minimum(): void
    {
        $fx = $this->createSurveyFixture();
        $sector = Department::query()->create(['company_id' => $fx->company->id, 'name' => 'Operação']);
        $ownerToken = $this->ownerToken($fx->company);
        $this->post("/boas-vindas/{$ownerToken}", $this->sevenAnswers())->assertSessionHasNoErrors();
        $gestao = basename($this->get("/boas-vindas/{$ownerToken}")->viewData('page')['props']['survey_url']);

        for ($i = 0; $i < 4; $i++) {
            $this->flushSession();
            $this->post(route('survey.public.submit', $fx->survey->public_token), $this->surveyAnswer($fx) + ['department_id' => $sector->id]);
        }
        $this->flushSession();
        $this->post(route('survey.public.submit', $gestao), $this->surveyAnswer($fx));

        $count = (int) SurveyResult::query()->where('survey_id', $fx->survey->id)->where('department_id', $sector->id)->whereNull('survey_template_section_id')->value('respondent_count');
        $this->assertSame(4, $count, 'Com 4 colaboradores o setor continua abaixo do mínimo; o empresário não o completa.');
        $this->assertFalse(in_array($sector->id, Nr1GroupPrivacy::publishableDepartmentIdsForSurvey($fx->survey->fresh()), true));
    }

    public function test_double_submit_of_the_survey_does_not_duplicate_the_owner_response(): void
    {
        $fx = $this->createSurveyFixture();
        $ownerToken = $this->ownerToken($fx->company);
        $this->post("/boas-vindas/{$ownerToken}", $this->sevenAnswers());
        $gestao = basename($this->get("/boas-vindas/{$ownerToken}")->viewData('page')['props']['survey_url']);

        $payload = $this->surveyAnswer($fx) + ['submission_key' => 'chave-unica-de-teste'];
        $this->post(route('survey.public.submit', $gestao), $payload)->assertRedirect();
        $this->post(route('survey.public.submit', $gestao), $payload)->assertRedirect();

        $this->assertSame(1, SurveyResponse::query()->where('audience', 'gestao')->count());
    }

    // ---- Colaborador: sequência, anonimato, bloqueio --------------------------------------------------------------

    public function test_employee_runs_the_sequence_and_continues_to_the_survey_in_both_brands(): void
    {
        $fx = $this->createSurveyFixture();
        $talentsToken = $this->employeeToken($fx->company);
        [$passegToken, $passegFx] = $this->inPasseg(function () {
            $fx = $this->createSurveyFixture();

            return [$this->employeeToken($fx->company), $fx];
        });

        foreach ([['talents', '', $talentsToken, $fx], ['passeg', '/passeg', $passegToken, $passegFx]] as [$tenant, $prefix, $token, $campaign]) {
            $url = $this->get("{$prefix}/colaboradores/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Perception/Employee')->where('tenant.key', $tenant)->has('flow.questions', 7))
                ->viewData('page')['props']['survey_url'];

            $this->assertStringEndsWith($campaign->survey->public_token, $url);
            $this->assertStringContainsString("{$prefix}/pesquisa/", $url);

            $this->post("{$prefix}/colaboradores/{$token}", $this->sevenAnswers())->assertSessionHasNoErrors();
            $this->post($url, $this->surveyAnswer($campaign) + ['department_id' => null])->assertRedirect();
        }

        $this->assertSame(2, DB::table('perception_employee_responses')->count());
        $this->assertSame(2, SurveyResponse::withoutTenantScope()->whereNull('audience')->count());
    }

    public function test_nothing_links_the_seven_answers_to_the_survey_answers(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->employeeToken($fx->company);

        $first = $this->get("/colaboradores/{$token}")->viewData('page')['props']['survey_url'];
        $this->post("/colaboradores/{$token}", $this->sevenAnswers())->assertSessionHasNoErrors();
        $second = $this->get("/colaboradores/{$token}")->viewData('page')['props']['survey_url'];
        $this->assertSame($first, $second, 'O endereço da pesquisa é o mesmo para todos: nada é montado por pessoa.');
        $this->assertStringNotContainsString('?', $first);

        $perception = Schema::getColumnListing('perception_employee_responses');
        $survey = Schema::getColumnListing('survey_responses');
        $this->assertSame([], array_values(array_filter($perception, fn ($c) => str_contains($c, 'survey') || str_contains($c, 'session') || str_contains($c, 'token'))));
        $this->assertSame([], array_values(array_filter($survey, fn ($c) => str_contains($c, 'perception') || $c === 'company_id')));
        // As únicas colunas em comum são as da infraestrutura (id e inquilino): sem chave que ligue uma resposta à outra.
        $this->assertEqualsCanonicalizing(['id', 'tenant_key'], array_values(array_intersect($perception, $survey)));

        $this->post($first, $this->surveyAnswer($fx));
        $this->assertSame(1, DB::table('perception_employee_responses')->count());
        $this->assertSame(1, SurveyResponse::query()->count());
    }

    public function test_provisional_employee_texts_go_straight_to_the_survey_and_refuse_the_post(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->employeeToken($fx->company);
        config(['perception.employee.questions.0.text' => '[TEXTO PROVISÓRIO] Pergunta', 'perception.employee.video.provisional' => true]);
        $surveyUrl = route('survey.public', ['token' => $fx->survey->public_token]);

        // Vídeo provisório: direto para a pesquisa de 39 perguntas, pelo mesmo endereço do fim das 7 perguntas.
        $this->get("/colaboradores/{$token}")->assertRedirect($surveyUrl);

        // Vídeo final: só o vídeo (sem enunciado, perguntas nem escala) e, ao terminar, a pesquisa.
        config(['perception.employee.video.provisional' => false]);
        $response = $this->get("/colaboradores/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Perception/Employee')
            ->where('video_only', true)
            ->where('survey_url', $surveyUrl)
            ->where('flow.questions', [])
            ->where('flow.intro', '')
            ->where('flow.video.src', asset('videos/colaborador.mp4')));
        $this->assertStringNotContainsString('PROVIS', (string) $response->getContent());

        $this->post("/colaboradores/{$token}", $this->sevenAnswers())->assertSessionHasErrors('answers');
        $this->assertSame(0, DB::table('perception_employee_responses')->count());
    }

    public function test_the_shipped_employee_config_is_still_provisional_so_the_real_link_stays_blocked(): void
    {
        // Sem a sobreposição do setUp(): o arquivo entregue ainda tem texto provisório (a troca é da gestão); o do
        // empresário já está final.
        $shipped = require config_path('perception.php');
        $texts = fn (string $audience) => [$shipped[$audience]['intro'], ...array_column($shipped[$audience]['questions'], 'text')];

        $this->assertNotEmpty(array_filter($texts('employee'), fn ($t) => str_contains($t, 'PROVISÓRIO')));
        $this->assertEmpty(array_filter($texts('owner'), fn ($t) => str_contains($t, 'PROVISÓRIO')));
    }

    // ---- Resultados no painel NR-1 --------------------------------------------------------------------------------

    public function test_results_of_the_journey_survey_show_up_in_the_nr1_panel(): void
    {
        $fx = $this->createSurveyFixture();
        $ownerToken = $this->ownerToken($fx->company);
        $this->post("/boas-vindas/{$ownerToken}", $this->sevenAnswers());
        $gestao = basename($this->get("/boas-vindas/{$ownerToken}")->viewData('page')['props']['survey_url']);
        $this->post(route('survey.public.submit', $gestao), $this->surveyAnswer($fx));
        $this->flushSession();
        $this->post(route('survey.public.submit', $fx->survey->public_token), $this->surveyAnswer($fx));

        // Com 2 respostas a amostra ainda está abaixo do mínimo: o painel não mostra o número (privacidade intacta).
        $companyAdmin = User::factory()->companyAdmin($fx->company->id)->create();
        $this->actingAs($companyAdmin)->get(route('nr1.visao-geral'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Nr1/Section')
            ->where('context.survey.id', $fx->survey->id)
            ->where('context.survey.respondents', null));

        // Com 4 colaboradores a mais (5 + o empresário = 6), o painel lê o total do mesmo lugar de sempre, empresário incluído.
        for ($i = 0; $i < 4; $i++) {
            $this->flushSession();
            $this->post(route('survey.public.submit', $fx->survey->public_token), $this->surveyAnswer($fx));
        }
        $this->actingAs($companyAdmin)->get(route('nr1.visao-geral'))->assertInertia(fn (Assert $page) => $page
            ->where('context.survey.respondents', 6));
        $this->assertSame(6, (int) SurveyResult::query()->where('survey_id', $fx->survey->id)->whereNull('department_id')->whereNull('survey_template_section_id')->value('respondent_count'));
    }

    // ---- Cards do admin e do portal -------------------------------------------------------------------------------

    public function test_admin_card_generates_deactivates_and_regenerates_the_owner_link(): void
    {
        $fx = $this->createSurveyFixture();
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.perception.show', $fx->company))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Companies/Perception')
            ->where('ownerLink.released', false)
            ->where('ownerLink.campaign.title', 'Campanha fixture'));

        $this->post(route('admin.companies.perception.owner.release', $fx->company))->assertRedirect();
        $this->get(route('admin.companies.perception.show', $fx->company))->assertInertia(fn (Assert $page) => $page
            ->where('ownerLink.active', true)
            ->where('ownerLink.url', fn ($url) => str_contains($url, '/boas-vindas/'))
            ->where('ownerLink.qr_url', fn ($url) => str_contains($url, '/boas-vindas/empresario/qr')));
        $this->get(route('admin.companies.perception.owner.qr', $fx->company))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

        $old = PerceptionOwnerLink::query()->firstOrFail()->token_encrypted;
        $this->post(route('admin.companies.perception.owner.regenerate', $fx->company))->assertRedirect();
        $this->get("/boas-vindas/{$old}")->assertNotFound();

        $this->post(route('admin.companies.perception.owner.deactivate', $fx->company))->assertRedirect();
        $this->get(route('admin.companies.perception.owner.qr', $fx->company))->assertNotFound();
    }

    public function test_portal_card_is_for_company_admin_of_the_own_company_only(): void
    {
        $fx = $this->createSurveyFixture();
        $other = Company::query()->create(['name' => 'Outra Empresa', 'is_active' => true]);
        $admin = User::factory()->companyAdmin($fx->company->id)->create();
        $user = User::factory()->companyUser($fx->company->id)->create();
        $otherAdmin = User::factory()->companyAdmin($other->id)->create();

        $this->actingAs($user)->get(route('client.dashboard'))->assertInertia(fn (Assert $page) => $page->where('ownerInvite', null));
        $this->actingAs($user)->post(route('client.owner-invite.release'))->assertForbidden();

        $this->actingAs($admin)->post(route('client.owner-invite.release'))->assertRedirect();
        $this->actingAs($admin)->get(route('client.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('ownerInvite.active', true)->where('ownerInvite.company_name', 'Empresa Fixture'));
        $this->get(route('client.owner-invite.qr'))->assertOk();

        // O company_admin de outra empresa nunca enxerga nem altera o link desta.
        $this->actingAs($otherAdmin)->get(route('client.owner-invite.qr'))->assertNotFound();
        $this->post(route('client.owner-invite.deactivate'))->assertNotFound();
        $this->assertTrue(PerceptionOwnerLink::query()->where('company_id', $fx->company->id)->firstOrFail()->active);
    }

    // ---- O fluxo antigo segue igual ----------------------------------------------------------------------------------

    public function test_the_old_flows_are_unchanged(): void
    {
        $fx = $this->createSurveyFixture();
        $admin = User::factory()->companyAdmin($fx->company->id)->create();

        // Modal do primeiro login: mesmo contrato, libera o link dos colaboradores e não toca nas tabelas novas.
        $this->actingAs($admin)->get(route('client.dashboard'))->assertInertia(fn (Assert $page) => $page->where('welcome.audience', 'owner'));
        $this->post(route('welcome.store'), $this->sevenAnswers())->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('perception_onboarding_responses')->count());
        $this->assertSame(1, DB::table('perception_employee_links')->count());
        $this->assertSame(0, DB::table('perception_owner_responses')->count());
        $this->assertSame(0, DB::table('perception_owner_links')->count());
        $this->post('/logout');

        // Pesquisa pública pelo link geral: mesma página, mesma gravação, público nulo.
        $this->get(route('survey.public', $fx->survey->public_token))->assertInertia(fn (Assert $page) => $page
            ->component('Survey/Take')->where('audience', null)->where('audienceLabel', null));
        $this->post(route('survey.public.submit', $fx->survey->public_token), $this->surveyAnswer($fx))->assertRedirect(route('survey.public.thanks', $fx->survey->public_token));
        $this->assertNull(SurveyResponse::query()->firstOrFail()->audience);
        $this->assertSame(0, SurveyAudienceLink::query()->count(), 'Nenhum link «Gestão» nasce sem a jornada do empresário.');
        $this->assertSame([], $fx->survey->audienceLinks()->get()->all());
    }

    /** Segunda campanha (ou variação) na mesma empresa, com o modelo da primeira. */
    private function createSurveyFixtureFor(Company $company, array $overrides = []): Survey
    {
        $template = $company->surveyTemplates()->first() ?? $this->createSurveyFixture()->template;

        return Survey::query()->create(array_merge([
            'company_id' => $company->id,
            'survey_template_id' => $template->id,
            'title' => 'Campanha extra',
            'public_token' => (string) Str::uuid(),
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'status' => 'active',
            'min_responses_for_breakdown' => 1,
        ], $overrides));
    }
}
