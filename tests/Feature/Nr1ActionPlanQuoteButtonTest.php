<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Models\ActionPlan;
use App\Models\Company;
use App\Models\Nr1Opportunity;
use App\Models\PsychosocialMeasure;
use App\Models\Survey;
use App\Models\User;
use App\Models\UserPermission;
use Database\Seeders\Nr1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Botão «Solicitar Orçamento Talents» do Plano de ação (PRD 8.9.5): aparece para a empresa sempre que há medidas no
 * plano já publicado para ela, nos dois modelos e seja qual for o status da campanha. Só com «ver» no Plano de ação,
 * vem desabilitado com o motivo e a rota recusa. Na prévia «Ver como o cliente», aparece igual.
 */
class Nr1ActionPlanQuoteButtonTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;

    private const REASON = 'Peça a um gestor com permissão de edição do Plano de ação.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function viewOnlyUser(int $companyId): User
    {
        $user = User::factory()->companyUser($companyId)->create();
        foreach ([PermissionModule::Pesquisas, PermissionModule::PlanosAcao] as $module) {
            UserPermission::query()->create(['user_workspace_id' => $user->workspaces()->firstOrFail()->id, 'module' => $module->value, 'action' => PermissionAction::View->value]);
        }

        return $user;
    }

    private function quotes(Survey $survey)
    {
        return Nr1Opportunity::query()->where('survey_id', $survey->id)->where('origin', Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE);
    }

    public function test_v11_shows_the_button_whatever_the_campaign_status_and_disables_it_for_view_only_users(): void
    {
        $this->seed(Nr1DemoSeeder::class);
        $company = Company::query()->where('name', Nr1DemoSeeder::COMPANY)->firstOrFail();
        $survey = Survey::query()->where('company_id', $company->id)->where('title', 'Campanha 2026')->firstOrFail();
        $admin = User::query()->where('email', 'demo-rh@demo-nr1.local')->firstOrFail();
        $this->quotes($survey)->delete();
        $url = route('client.surveys.action-plan.quote', $survey->id);

        // Campanha «Ativa» ou encerrada: o status não decide o botão.
        foreach (['active', 'closed'] as $status) {
            $survey->forceFill(['status' => $status])->save();
            $this->actingAs($admin)->get(route('nr1.plano-de-acao', ['campanha' => $survey->id]))->assertOk()
                ->assertInertia(fn (Assert $p) => $p
                    ->where('section.plan.quote.show', true)
                    ->where('section.plan.quote.url', $url)
                    ->where('section.plan.quote.disabledReason', null));
        }

        // Só «ver» no Plano de ação: o botão aparece desabilitado com o motivo; a rota continua recusando.
        $viewer = $this->viewOnlyUser($company->id);
        $this->actingAs($viewer)->get(route('nr1.plano-de-acao', ['campanha' => $survey->id]))->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('section.plan.quote.show', true)
                ->where('section.plan.quote.url', null)
                ->where('section.plan.quote.disabledReason', self::REASON));
        $this->actingAs($viewer)->post($url)->assertForbidden();
        $this->assertSame(0, $this->quotes($survey)->count());

        // Prévia «Ver como o cliente»: o mesmo botão (o clique é bloqueado na tela).
        $owner = User::query()->where('email', 'demo-owner@talents.local')->firstOrFail();
        $this->actingAs($owner)->getJson(route('nr1.preview', ['section' => 'plano-de-acao', 'empresa' => $company->id, 'campanha' => $survey->id]))
            ->assertOk()
            ->assertJsonPath('section.plan.quote.show', true)
            ->assertJsonPath('section.plan.quote.url', $url);

        // Sem publicação, a empresa não vê o plano: o botão não aparece e a rota recusa.
        $survey->forceFill(['published_at' => null])->save();
        $this->actingAs($admin)->post($url)->assertNotFound();
        $this->assertSame(0, $this->quotes($survey)->count());
    }

    public function test_previous_model_shows_the_button_after_the_opinion_is_published_and_accepts_the_request(): void
    {
        $f = $this->createSurveyFixture();
        $this->assertFalse($f->survey->usesReviewFlow());
        PsychosocialMeasure::query()->create([
            'survey_id' => $f->survey->id,
            'company_id' => $f->company->id,
            'factor_label' => 'Demandas e sobrecarga',
            'evidence_basis' => PsychosocialMeasure::BASIS_QUESTIONNAIRE_INDICATION,
            'measure_description' => 'Organizar a carga da equipe do setor.',
            'origin' => PsychosocialMeasure::ORIGIN_ENGINE_SUGGESTION,
            'status' => PsychosocialMeasure::STATUS_TO_APPROVE,
        ]);
        $admin = User::factory()->companyAdmin($f->company->id)->create();
        $url = route('client.surveys.action-plan.quote', $f->survey->id);

        // Antes de publicar o parecer, a empresa não vê o plano; o serviço também recusa o pedido.
        $this->actingAs($admin)->get(route('nr1.plano-de-acao'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('section.legacy.plan.locked', true)->where('section.legacy.plan.action', null));
        $this->actingAs($admin)->from(route('nr1.plano-de-acao'))->post($url)
            ->assertSessionHas('error', 'O plano de ação ainda não foi publicado para a empresa.');
        $this->assertSame(0, $this->quotes($f->survey)->count());

        ActionPlan::query()->create(['company_id' => $f->company->id, 'survey_id' => $f->survey->id, 'admin_published_at' => now()]);

        $this->actingAs($admin)->get(route('nr1.plano-de-acao'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('section.legacy.plan.action.quote.show', true)
                ->where('section.legacy.plan.action.quote.url', $url)
                ->where('section.legacy.plan.action.quote.open', null));

        $viewer = $this->viewOnlyUser($f->company->id);
        $this->actingAs($viewer)->get(route('nr1.plano-de-acao'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('section.legacy.plan.action.quote.url', null)
                ->where('section.legacy.plan.action.quote.disabledReason', self::REASON));
        $this->actingAs($viewer)->post($url)->assertForbidden();

        // Pedido aceito no modelo anterior, com a proteção contra duplicidade.
        $this->actingAs($admin)->from(route('nr1.plano-de-acao'))->post($url)
            ->assertSessionHas('success', 'Orçamento solicitado. A Talents entrará em contato.');
        $this->assertStringContainsString('Organizar a carga da equipe do setor.', (string) $this->quotes($f->survey)->sole()->need);
        $this->actingAs($admin)->from(route('nr1.plano-de-acao'))->post($url)
            ->assertSessionHas('error', 'Já existe uma solicitação de orçamento em aberto para esta campanha. A Talents entrará em contato.');
        $this->assertSame(1, $this->quotes($f->survey)->count());

        // Prévia do admin: o mesmo botão do cliente, com o pedido em aberto.
        $owner = User::factory()->talentsOwner()->create();
        $this->actingAs($owner)->getJson(route('nr1.preview', ['section' => 'plano-de-acao', 'empresa' => $f->company->id, 'campanha' => $f->survey->id]))
            ->assertOk()
            ->assertJsonPath('section.legacy.plan.action.quote.show', true)
            ->assertJsonPath('section.legacy.plan.action.quote.open.status_label', 'Nova');
    }
}
