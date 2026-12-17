<?php

namespace Tests\Feature\Perception;

use App\Models\Company;
use App\Models\PerceptionEmployeeLink;
use App\Models\PerceptionEmployeeResponse;
use App\Models\PerceptionOnboardingResponse;
use App\Models\User;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionQuestionnaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Boas-vindas com vídeo + questionário de percepção (PRD 7.14, fluxo definitivo): modal do empresário, link dos
 * colaboradores (só o vídeo e, depois, a pesquisa NR-1; as 7 perguntas saíram do fluxo dele), página pública anônima,
 * grupo mínimo das respostas já gravadas e isolamento entre empresas e inquilinos.
 */
class PerceptionWelcomeTest extends TestCase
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

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::query()->create(['name' => 'Empresa Alfa', 'is_active' => true]);
        $this->useEmployeeTexts('Pergunta de teste');
    }

    /** Textos de teste do questionário do colaborador: o fluxo não depende do que está no config. */
    private function useEmployeeTexts(string $question, string $intro = 'Enunciado de teste'): void
    {
        config([
            'perception.employee.intro' => $intro,
            'perception.employee.questions' => array_map(
                fn (string $dimension) => ['dimension' => $dimension, 'text' => $question],
                self::DIMENSIONS,
            ),
        ]);
    }

    // ---- As 7 perguntas não chegam mais ao colaborador -----------------------------------------------------------------

    /** Sem campanha aberta: nem perguntas nem «Questionário em preparação», só o aviso de que a pesquisa não abriu. */
    public function test_provisional_texts_never_reach_the_employee_in_either_tenant(): void
    {
        $paths = [
            '/colaboradores/'.$this->releaseLinkFor($this->company),
            '/passeg/colaboradores/'.$this->releasePassegLink(),
        ];

        foreach ([['[TEXTO PROVISÓRIO] Pergunta', 'Enunciado de teste'], ['Pergunta', '[TEXTO PROVISÓRIO] Enunciado']] as [$question, $intro]) {
            $this->useEmployeeTexts($question, $intro);

            foreach ($paths as $path) {
                $response = $this->get($path)->assertOk()
                    ->assertInertia(fn ($page) => $page
                        ->component('Perception/EmployeeNotice')
                        ->where('title', 'A pesquisa ainda não foi aberta')
                        ->missing('flow')
                        ->missing('token'));
                $this->assertStringNotContainsString('Questionário em preparação', (string) $response->getContent());
                $this->assertStringNotContainsString('PROVIS', (string) $response->getContent());

                // O envio antigo das 7 perguntas é recusado sem gravar.
                $this->post($path, $this->employeePayload())->assertNotFound();
            }
        }

        $this->assertSame(0, DB::table('perception_employee_responses')->count(), 'Nada é gravado em nenhum inquilino.');
    }

    /** Com campanha aberta e textos prontos: o colaborador vê só o vídeo e segue para a pesquisa; as 7 perguntas não voltam. */
    public function test_ready_texts_do_not_bring_the_seven_questions_back_in_either_tenant(): void
    {
        $paths = [
            'talents' => '/colaboradores/'.$this->releaseLinkFor($this->createSurveyFixture()->company),
            'passeg' => '/passeg/colaboradores/'.$this->inPasseg(function () {
                $company = $this->createSurveyFixture()->company;

                return app(PerceptionEmployeeLinks::class)->release($company, User::factory()->companyAdmin($company->id)->create())->token_encrypted;
            }),
        ];

        foreach ($paths as $tenant => $path) {
            $response = $this->get($path)->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Perception/Employee')
                    ->where('tenant.key', $tenant)
                    ->where('flow.questions', [])
                    ->where('flow.scale', [])
                    ->where('survey_url', fn ($url) => str_contains((string) $url, '/pesquisa/')));
            $this->assertStringNotContainsString('Pergunta de teste', (string) $response->getContent());
            $this->post($path, $this->employeePayload())->assertNotFound();
        }

        $this->assertSame(0, DB::table('perception_employee_responses')->count());
    }

    public function test_invite_card_tells_the_survey_state_and_not_the_questionnaire(): void
    {
        $this->company->update(['nr1_access' => true]);
        $this->releaseLinkFor($this->company);
        $admin = User::query()->where('email', 'admin-alfa@exemplo.test')->firstOrFail();

        // O card avisa a situação da pesquisa NR-1 do link; os textos das 7 perguntas não contam mais.
        foreach (['Pergunta de teste', '[TEXTO PROVISÓRIO] Pergunta'] as $question) {
            $this->useEmployeeTexts($question);

            $this->actingAs($admin)->get(route('client.dashboard'))
                ->assertInertia(fn ($page) => $page
                    ->where('teamInvite.survey_state', 'not_open')
                    ->missing('teamInvite.questionnaire_ready')
                    ->where('teamInvite.url', fn ($url) => str_contains((string) $url, '/colaboradores/')));
        }

        // Com o NR-1 desligado na empresa, o card não é oferecido.
        $this->company->update(['nr1_access' => false]);
        $this->actingAs($admin)->get(route('client.dashboard'))->assertInertia(fn ($page) => $page->where('teamInvite', null));
    }

    private function releasePassegLink(): string
    {
        return $this->inPasseg(function () {
            $company = Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]);
            $admin = User::factory()->companyAdmin($company->id)->create();

            return app(PerceptionEmployeeLinks::class)->release($company, $admin)->token_encrypted;
        });
    }

    // ---- Modal do empresário -------------------------------------------------------------------------------------

    public function test_admins_and_company_admin_see_the_modal_and_company_user_does_not(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        $teamMember = User::factory()->superAdmin()->create();
        $companyAdmin = User::factory()->companyAdmin($this->company->id)->create();
        $companyUser = User::factory()->companyUser($this->company->id)->create();

        foreach ([$owner, $teamMember, $companyAdmin] as $user) {
            $this->actingAs($user)->get(route('profile.edit'))->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('welcome.audience', 'owner')
                    ->has('welcome.questions', 7)
                    ->where('welcome.questions.0.dimension', 'demandas_sobrecarga')
                    ->where('welcome.intro', 'Considere os últimos meses e responda com base no que você percebeu na sua empresa.')
                    ->has('welcome.scale', 4)
                    ->where('welcome.scale.0.label', 'Nunca')
                    ->where('welcome.scale.3.label', 'Sempre')
                    ->where('welcome.video.src', asset('videos/empresario-talents-v2.mp4'))
                    ->where('welcome.video.poster', asset('videos/empresario-talents-v2.jpg')));
        }

        $this->actingAs($companyUser)->get(route('client.dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('welcome', null)->where('teamInvite', null));
    }

    public function test_passeg_uses_the_same_final_owner_video(): void
    {
        $talents = PerceptionQuestionnaire::payload('owner')['video'];
        $this->assertStringEndsWith('videos/empresario-talents-v2.mp4', $talents['src']);
        $this->assertStringEndsWith('videos/empresario-talents-v2.jpg', $talents['poster']);

        $passeg = $this->inPasseg(fn () => PerceptionQuestionnaire::payload('owner')['video']);
        $this->assertStringEndsWith('videos/empresario-talents-v2.mp4', $passeg['src']);
        $this->assertStringEndsWith('videos/empresario-talents-v2.jpg', $passeg['poster']);
        $this->assertFileExists(public_path('videos/empresario-talents-v2.mp4'));
        $this->assertFileExists(public_path('videos/empresario-talents-v2.jpg'));
    }

    public function test_modal_reappears_until_answers_are_saved_and_never_after(): void
    {
        $companyAdmin = User::factory()->companyAdmin($this->company->id)->create();

        $this->actingAs($companyAdmin)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page->whereNot('welcome', null));
        // Saiu no meio (logout) e voltou: o modal continua.
        $this->post(route('logout'));
        $this->actingAs($companyAdmin)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page->whereNot('welcome', null));

        $this->actingAs($companyAdmin)->post(route('welcome.store'), $this->ownerPayload())->assertSessionHasNoErrors();

        $this->actingAs($companyAdmin)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page->where('welcome', null));
        $this->post(route('logout'));
        $this->actingAs($companyAdmin)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page->where('welcome', null));
    }

    public function test_validation_requires_seven_answers_between_one_and_four(): void
    {
        $owner = User::factory()->talentsOwner()->create();

        $missing = $this->ownerPayload();
        unset($missing['answers']['percepcao_organizacional']);
        $this->actingAs($owner)->post(route('welcome.store'), $missing)->assertSessionHasErrors();

        foreach ([0, 5, 'x', null] as $invalid) {
            $payload = $this->ownerPayload();
            $payload['answers']['lideranca_gestao'] = $invalid;
            $this->actingAs($owner)->post(route('welcome.store'), $payload)->assertSessionHasErrors('answers.lideranca_gestao');
        }

        $extra = $this->ownerPayload();
        $extra['answers']['outra'] = 2;
        $this->actingAs($owner)->post(route('welcome.store'), $extra)->assertSessionHasErrors('answers');

        $this->assertSame(0, PerceptionOnboardingResponse::query()->count());
    }

    public function test_admin_answers_are_saved_without_company_and_release_no_link(): void
    {
        $owner = User::factory()->talentsOwner()->create();

        $this->actingAs($owner)->post(route('welcome.store'), $this->ownerPayload(3) + ['video_completed' => true])
            ->assertSessionHasNoErrors();

        $response = PerceptionOnboardingResponse::query()->sole();
        $this->assertSame($owner->id, $response->user_id);
        $this->assertNull($response->company_id);
        $this->assertSame('owner', $response->audience);
        $this->assertTrue($response->video_completed);
        $this->assertCount(7, $response->answers);
        $this->assertSame(['dimension' => 'demandas_sobrecarga', 'value' => 3], $response->answers[0]);
        $this->assertSame(0, PerceptionEmployeeLink::query()->count());

        // Segundo envio (duas abas) não duplica.
        $this->actingAs($owner)->post(route('welcome.store'), $this->ownerPayload(1));
        $this->assertSame(1, PerceptionOnboardingResponse::query()->count());
    }

    public function test_first_company_admin_releases_the_link_and_others_still_answer_once(): void
    {
        $this->company->update(['nr1_access' => true]);
        $first = User::factory()->companyAdmin($this->company->id)->create();
        $second = User::factory()->companyAdmin($this->company->id)->create();
        $companyUser = User::factory()->companyUser($this->company->id)->create();

        $this->actingAs($companyUser)->post(route('welcome.store'), $this->ownerPayload())->assertForbidden();

        $this->actingAs($first)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page->where('teamInvite.released', false)->where('teamInvite.url', null)->where('teamInvite.can_release', false));
        $this->actingAs($first)->get(route('client.team-invite.qr'))->assertNotFound();

        $this->actingAs($first)->post(route('welcome.store'), $this->ownerPayload())->assertSessionHasNoErrors();
        $link = PerceptionEmployeeLink::query()->sole();
        $this->assertSame($this->company->id, $link->company_id);
        $this->assertSame($first->id, $link->released_by);
        $this->assertTrue($link->active);

        $this->actingAs($second)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->whereNot('welcome', null)
                ->where('teamInvite.released', true)
                ->where('teamInvite.active', true)
                ->where('teamInvite.url', fn ($url) => str_contains((string) $url, '/colaboradores/')));
        $this->actingAs($second)->post(route('welcome.store'), $this->ownerPayload(2))->assertSessionHasNoErrors();

        $this->assertSame(1, PerceptionEmployeeLink::query()->count());
        $this->assertSame(2, PerceptionOnboardingResponse::query()->where('company_id', $this->company->id)->count());
        $this->actingAs($first)->get(route('client.team-invite.qr'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($companyUser)->get(route('client.team-invite.qr'))->assertForbidden();
    }

    // ---- Link e página pública dos colaboradores --------------------------------------------------------------------

    public function test_no_link_exists_before_the_owner_completes(): void
    {
        $this->get('/colaboradores/'.str_repeat('a', 48))->assertNotFound();
        $this->assertSame(0, PerceptionEmployeeLink::query()->count());
    }

    public function test_employee_page_is_only_the_video_and_the_old_post_and_thanks_go_nowhere(): void
    {
        $fx = $this->createSurveyFixture();
        $token = $this->releaseLinkFor($fx->company);

        $this->get("/colaboradores/{$token}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Perception/Employee')
                ->where('company.name', 'Empresa Fixture')
                ->where('flow.audience', 'employee')
                ->where('flow.questions', [])
                ->where('flow.video.src', asset('videos/colaborador.mp4'))
                ->where('survey_url', route('survey.public', ['token' => $fx->survey->public_token])));

        // O envio das 7 perguntas saiu do fluxo do colaborador; a antiga página de agradecimento volta ao link.
        $this->post("/colaboradores/{$token}", $this->employeePayload(4))->assertNotFound();
        $this->get("/colaboradores/{$token}/obrigado")->assertRedirect(route('perception.employee.show', ['token' => $token]));
        $this->assertSame(0, PerceptionEmployeeResponse::query()->count());
    }

    public function test_deactivated_and_regenerated_links(): void
    {
        $token = $this->releaseLinkFor($this->company);
        $admin = User::query()->where('email', 'admin-alfa@exemplo.test')->firstOrFail();

        $this->actingAs($admin)->post(route('client.team-invite.deactivate'))->assertRedirect();
        $this->post('/logout');
        $this->get("/colaboradores/{$token}")->assertNotFound();
        $this->post("/colaboradores/{$token}", $this->employeePayload())->assertNotFound();

        $owner = User::factory()->talentsOwner()->create();
        $this->actingAs($owner)->post(route('admin.companies.perception.regenerate', $this->company))->assertRedirect();
        $link = PerceptionEmployeeLink::query()->sole();
        $newToken = $link->token_encrypted;
        $this->assertTrue($link->active);
        $this->assertNotSame($token, $newToken);
        $this->assertNotNull($link->regenerated_at);

        $this->get("/colaboradores/{$token}")->assertNotFound();
        $this->get("/colaboradores/{$newToken}")->assertOk();
        $this->assertStringNotContainsString($newToken, (string) DB::table('perception_employee_links')->value('token_encrypted'), 'Token criptografado no banco.');
        $this->assertSame(hash('sha256', $newToken), DB::table('perception_employee_links')->value('token_hash'));
    }

    public function test_token_of_one_tenant_is_not_found_under_the_other_prefix(): void
    {
        $talentsToken = $this->releaseLinkFor($this->company);
        $passegToken = $this->inPasseg(function () {
            $company = Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]);
            $admin = User::factory()->companyAdmin($company->id)->create();

            return app(PerceptionEmployeeLinks::class)->release($company, $admin)->token_encrypted;
        });

        $this->get("/passeg/colaboradores/{$talentsToken}")->assertNotFound();
        $this->post("/passeg/colaboradores/{$talentsToken}", $this->employeePayload())->assertNotFound();
        $this->get("/colaboradores/{$passegToken}")->assertNotFound();

        $this->post("/colaboradores/{$passegToken}", $this->employeePayload())->assertNotFound();

        // No próprio prefixo o link abre (com a marca da PASSEG) e o envio antigo continua recusado.
        $this->get("/passeg/colaboradores/{$passegToken}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('company.name', 'Cliente PASSEG')->where('tenant.key', 'passeg'));
        $this->post("/passeg/colaboradores/{$passegToken}", $this->employeePayload())->assertNotFound();

        $this->assertSame(0, DB::table('perception_employee_responses')->count(), 'Nada é gravado em nenhum inquilino.');
    }

    public function test_employee_answers_carry_nothing_that_identifies_the_person(): void
    {
        $this->assertSame(
            ['answers', 'company_id', 'completed_month', 'id', 'tenant_key'],
            collect(Schema::getColumnListing('perception_employee_responses'))->sort()->values()->all(),
        );

        $fx = $this->createSurveyFixture();
        $token = $this->releaseLinkFor($fx->company);
        $marker = 'Agente-Unico-Rastreavel-42';
        // Envio com dados de quem abriu: recusado, e nada (nem a linha) é gravado.
        $this->withHeaders(['User-Agent' => $marker])
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
            ->post("/colaboradores/{$token}", $this->employeePayload() + ['name' => 'Fulano', 'email' => 'fulano@exemplo.test'])
            ->assertNotFound();
        $this->assertSame(0, DB::table('perception_employee_responses')->count());

        // A página do link não monta nada por pessoa: o endereço da pesquisa é o mesmo para todos.
        $page = $this->withHeaders(['User-Agent' => $marker])->get("/colaboradores/{$token}")->assertOk();
        $props = json_encode($page->viewData('page')['props']);
        foreach ([$marker, '203.0.113.77'] as $identifier) {
            $this->assertStringNotContainsString($identifier, $props);
        }

        // Payload da página pública: só o necessário (sem ids de empresa ou link).
        $this->get("/colaboradores/{$token}")->assertInertia(fn ($page) => $page
            ->where('company', fn ($company) => array_keys($company->toArray()) === ['name'])
            ->missing('company.id')
            ->missing('link'));
    }

    // ---- Resultado e grupo mínimo -----------------------------------------------------------------------------------

    public function test_results_respect_the_minimum_group(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        $this->releaseLinkFor($this->company);
        $this->seedEmployeeResponses($this->company, 4, 2);

        $this->actingAs($owner)->get(route('admin.companies.perception.show', $this->company))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Companies/Perception')
                ->where('results.responses', 4)
                ->where('results.minimum', 5)
                ->where('results.sufficient', false)
                ->where('results.dimensions', [])
                ->where('link.responses_count', 4));

        $this->seedEmployeeResponses($this->company, 1, 4);
        $this->actingAs($owner)->get(route('admin.companies.perception.show', $this->company))
            ->assertInertia(fn ($page) => $page
                ->where('results.sufficient', true)
                ->has('results.dimensions', 7)
                ->where('results.dimensions.0.average', 2.4)
                ->where('results.dimensions.0.label', 'Demandas e Sobrecarga'));

        // A configuração só sobe o mínimo, nunca desce do piso de 5.
        config(['perception.min_group_size' => 8]);
        $this->actingAs($owner)->get(route('admin.companies.perception.show', $this->company))
            ->assertInertia(fn ($page) => $page->where('results.minimum', 8)->where('results.sufficient', false)->where('results.dimensions', []));
        config(['perception.min_group_size' => 2]);
        $this->actingAs($owner)->get(route('admin.companies.perception.show', $this->company))
            ->assertInertia(fn ($page) => $page->where('results.minimum', 5));
    }

    // ---- Isolamento (IDOR e inquilinos) -----------------------------------------------------------------------------

    public function test_company_admin_only_sees_and_manages_the_own_company_link(): void
    {
        $this->company->update(['nr1_access' => true]);
        $other = Company::query()->create(['name' => 'Empresa Beta', 'is_active' => true, 'nr1_access' => true]);
        $this->releaseLinkFor($this->company);
        $otherToken = $this->releaseLinkFor($other, 'admin-beta@exemplo.test');
        $this->seedEmployeeResponses($other, 3, 1);

        $alfaAdmin = User::query()->where('email', 'admin-alfa@exemplo.test')->firstOrFail();
        $this->actingAs($alfaAdmin)->get(route('client.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('teamInvite.company_name', 'Empresa Alfa')
                ->where('teamInvite.responses_count', 0)
                ->where('teamInvite.url', fn ($url) => ! str_contains((string) $url, $otherToken)));

        // As ações não recebem empresa da requisição: só a do workspace ativo muda.
        $this->actingAs($alfaAdmin)->post(route('client.team-invite.deactivate'), ['company_id' => $other->id]);
        $this->assertTrue((bool) PerceptionEmployeeLink::query()->where('company_id', $other->id)->value('active'));
        $this->assertFalse((bool) PerceptionEmployeeLink::query()->where('company_id', $this->company->id)->value('active'));

        // Admin do portal não acessa a tela do admin.
        $this->actingAs($alfaAdmin)->get(route('admin.companies.perception.show', $other))->assertForbidden();
    }

    /**
     * Exceção de mão única (PRD 2.7): a equipe da Talents abre a tela de Boas-vindas do cliente da PASSEG com os dados
     * da PASSEG; a tela da empresa da Talents não soma nada da PASSEG; a PASSEG não alcança a empresa da Talents.
     */
    public function test_admin_screens_and_counts_are_isolated_between_tenants(): void
    {
        [$passegCompany, $passegOwner] = $this->inPasseg(function () {
            $company = Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]);
            $admin = User::factory()->companyAdmin($company->id)->create();
            app(PerceptionEmployeeLinks::class)->release($company, $admin);
            $this->seedEmployeeResponses($company, 6, 3);

            return [$company, User::factory()->talentsOwner()->create()];
        });
        $this->seedEmployeeResponses($this->company, 2, 1);

        $owner = User::factory()->talentsOwner()->create();
        $this->actingAs($owner)->get(route('admin.companies.perception.show', $passegCompany->id))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('company.name', 'Cliente PASSEG')
                ->where('link.released', true)
                ->where('link.responses_count', 6)
                ->where('results.responses', 6));

        $this->actingAs($owner)->get(route('admin.companies.perception.show', $this->company))
            ->assertInertia(fn ($page) => $page->where('link.released', false)->where('link.responses_count', 2)->where('results.responses', 2));

        // A PASSEG não vê a empresa da Talents (nem a tela, nem os números).
        $this->actingAs($passegOwner)->get('/passeg/admin/companies/'.$this->company->id.'/boas-vindas')->assertNotFound();
        $this->assertSame(6, $this->inPasseg(fn () => PerceptionEmployeeResponse::query()->count()));
        $this->assertSame(2, PerceptionEmployeeResponse::query()->count());
    }

    // ---- Apoio ------------------------------------------------------------------------------------------------------

    /** @return array{answers: array<string, int>} */
    private function ownerPayload(int $value = 2): array
    {
        return ['answers' => array_fill_keys(self::DIMENSIONS, $value)];
    }

    /** @return array{answers: array<string, int>} */
    private function employeePayload(int $value = 2): array
    {
        return ['answers' => array_fill_keys(self::DIMENSIONS, $value)];
    }

    /** Um company_admin conclui o questionário e libera o link; devolve o token. */
    private function releaseLinkFor(Company $company, string $email = 'admin-alfa@exemplo.test'): string
    {
        $admin = User::factory()->companyAdmin($company->id)->create(['email' => $email]);
        $this->actingAs($admin)->post(route('welcome.store'), $this->ownerPayload())->assertSessionHasNoErrors();
        $this->post(route('logout'));

        return PerceptionEmployeeLink::query()->where('company_id', $company->id)->firstOrFail()->token_encrypted;
    }

    public function test_videos_e_posters_das_boas_vindas_existem_em_public_com_o_tipo_certo(): void
    {
        foreach (['owner', 'employee'] as $audience) {
            $video = (array) config("perception.{$audience}.video");

            foreach (['src' => 'video/mp4', 'poster' => 'image/jpeg'] as $key => $mime) {
                $path = public_path((string) $video[$key]);

                $this->assertFileExists($path, "{$audience}.video.{$key} não está em public/ (não foi para o deploy?)");
                $this->assertGreaterThan(0, filesize($path));
                $this->assertSame($mime, mime_content_type($path));
            }

            // O MP4 precisa de faststart (moov antes de mdat) para tocar por Range sem baixar tudo.
            $head = (string) file_get_contents(public_path((string) $video['src']), false, null, 0, 65536);
            $moov = strpos($head, 'moov');
            $mdat = strpos($head, 'mdat');
            $this->assertNotFalse($moov, "{$audience}.video.src sem faststart");
            $this->assertTrue($mdat === false || $moov < $mdat, "{$audience}.video.src com mdat antes do moov");
        }
    }

    public function test_arquivos_de_video_nao_sao_excluidos_do_git_nem_da_imagem_docker(): void
    {
        $ignored = array_merge(
            file(base_path('.gitignore'), FILE_IGNORE_NEW_LINES) ?: [],
            file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES) ?: [],
        );

        foreach ($ignored as $line) {
            $line = trim($line);
            $this->assertFalse(
                $line !== '' && $line[0] !== '#' && (str_contains($line, 'videos') || str_contains($line, '.mp4') || $line === 'public' || $line === '/public'),
                "Regra de ignore exclui os vídeos: {$line}"
            );
        }
    }

    private function seedEmployeeResponses(Company $company, int $count, int $value): void
    {
        for ($i = 0; $i < $count; $i++) {
            PerceptionEmployeeResponse::query()->create([
                'company_id' => $company->id,
                'answers' => array_map(fn ($d) => ['dimension' => $d, 'value' => $value], self::DIMENSIONS),
                'completed_month' => now()->format('Y-m'),
            ]);
        }
    }
}
