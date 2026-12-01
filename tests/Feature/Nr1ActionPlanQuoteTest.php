<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CompanyNoticeEventKind;
use App\Models\Company;
use App\Models\CompanyNotice;
use App\Models\Nr1Opportunity;
use App\Models\Survey;
use App\Models\User;
use Database\Seeders\Nr1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * «Solicitar orçamento Talents» no Plano de ação (V11): a empresa pede o orçamento das medidas do plano (reaproveita a
 * fila de oportunidades NR-1, origem «Orçamento do plano de ação»), sem duplicar pedido em aberto da mesma campanha; a
 * Talents recebe o aviso «Nova solicitação de proposta» e vê/atualiza os pedidos em «Orçamentos solicitados»; a empresa
 * nunca recebe a lista nem acessa a rota de status.
 */
class Nr1ActionPlanQuoteTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Survey $survey;

    private User $owner;

    private User $companyAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Nr1DemoSeeder::class);
        $this->company = Company::query()->where('name', Nr1DemoSeeder::COMPANY)->firstOrFail();
        $this->survey = Survey::query()->where('company_id', $this->company->id)->where('title', 'Campanha 2026')->firstOrFail();
        $this->owner = User::query()->where('email', 'demo-owner@talents.local')->firstOrFail();
        $this->companyAdmin = User::query()->where('email', 'demo-rh@demo-nr1.local')->firstOrFail();
        Nr1Opportunity::query()->where('origin', Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE)->delete();
        CompanyNotice::query()->delete();
    }

    private function quotes()
    {
        return Nr1Opportunity::query()->where('survey_id', $this->survey->id)->where('origin', Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE);
    }

    private function requestQuote(User $user, ?Survey $survey = null)
    {
        return $this->actingAs($user)
            ->from(route('nr1.plano-de-acao', ['campanha' => ($survey ?? $this->survey)->id]))
            ->post(route('client.surveys.action-plan.quote', ($survey ?? $this->survey)->id));
    }

    public function test_company_requests_a_quote_with_the_plan_measures_and_talents_is_notified(): void
    {
        $this->actingAs($this->companyAdmin)->get(route('nr1.plano-de-acao', ['campanha' => $this->survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.plan.quote.url', route('client.surveys.action-plan.quote', $this->survey->id))
                ->where('section.plan.quote.open', null)
                ->where('section.plan.quotes', null));
        $this->assertSame(0, $this->quotes()->count(), 'abrir a tela não cria pedido');

        $this->requestQuote($this->companyAdmin)->assertSessionHas('success', 'Orçamento solicitado. A Talents entrará em contato.');

        $quote = $this->quotes()->sole();
        $this->assertSame($this->company->id, (int) $quote->company_id);
        $this->assertSame($this->companyAdmin->id, (int) $quote->requested_by);
        $this->assertSame(Nr1Opportunity::STATUS_NEW, $quote->status);
        $this->assertNotNull($quote->created_at);
        $this->assertStringContainsString('Demandas e Sobrecarga', (string) $quote->need, 'as medidas do plano vão no pedido');
        $this->assertSame(6, substr_count((string) $quote->need, "\n") + 1);

        $notice = CompanyNotice::query()->where('event_kind', CompanyNoticeEventKind::Nr1ProposalRequested)->sole();
        $this->assertSame('Nova solicitação de proposta', $notice->title);
        $this->assertNull($notice->company_id, 'aviso só para a Talents');

        $this->actingAs($this->companyAdmin)->get(route('nr1.plano-de-acao', ['campanha' => $this->survey->id]))
            ->assertInertia(fn (Assert $page) => $page->where('section.plan.quote.open.status_label', 'Nova'));
    }

    public function test_duplicate_open_request_is_blocked_and_answered_one_releases_a_new_request(): void
    {
        $this->requestQuote($this->companyAdmin)->assertSessionHas('success');
        $this->requestQuote($this->companyAdmin)
            ->assertSessionHas('error', 'Já existe uma solicitação de orçamento em aberto para esta campanha. A Talents entrará em contato.');
        $this->assertSame(1, $this->quotes()->count());
        $this->assertSame(1, CompanyNotice::query()->where('event_kind', CompanyNoticeEventKind::Nr1ProposalRequested)->count());

        // «Em análise» continua em aberto; «Respondida» libera novo pedido.
        $quote = $this->quotes()->sole();
        $this->changeStatus($this->owner, $quote, 'in_review')->assertSessionHas('success');
        $this->requestQuote($this->companyAdmin)->assertSessionHas('error');
        $this->changeStatus($this->owner, $quote, 'answered')->assertSessionHas('success');
        $this->assertNull($quote->fresh()->open_key);

        $this->requestQuote($this->companyAdmin)->assertSessionHas('success');
        $this->assertSame(2, $this->quotes()->count());

        // Reabrir a respondida enquanto há outra em aberto é recusado.
        $this->changeStatus($this->owner, $quote, 'new')->assertSessionHas('error', 'A campanha já tem outra solicitação de orçamento em aberto.');
        $this->assertSame(Nr1Opportunity::STATUS_PROPOSAL_SENT, $quote->fresh()->status);
    }

    public function test_talents_sees_the_requests_modal_and_changes_the_status(): void
    {
        $this->requestQuote($this->companyAdmin);
        $quote = $this->quotes()->sole();

        $this->actingAs($this->owner)->get(route('nr1.plano-de-acao', ['empresa' => $this->company->id, 'campanha' => $this->survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.plan.quote', null)
                ->where('section.plan.quotes.open_count', 1)
                ->where('section.plan.quotes.statuses', ['new' => 'Nova', 'in_review' => 'Em análise', 'answered' => 'Respondida'])
                ->has('section.plan.quotes.rows', 1)
                ->where('section.plan.quotes.rows.0.company', Nr1DemoSeeder::COMPANY)
                ->where('section.plan.quotes.rows.0.survey', 'Campanha 2026')
                ->where('section.plan.quotes.rows.0.requester', 'Demo RH')
                ->where('section.plan.quotes.rows.0.status_label', 'Nova')
                ->where('section.plan.quotes.rows.0.url', route('admin.companies.surveys.action-plan-quotes.status', [$this->company->id, $this->survey->id, $quote->id])));

        $this->changeStatus($this->owner, $quote, 'in_review')->assertSessionHas('success', 'Situação do orçamento atualizada.');
        $this->assertSame(Nr1Opportunity::STATUS_IN_CONTACT, $quote->fresh()->status);
        $this->assertTrue($quote->events()->where('action', 'status_changed')->where('user_id', $this->owner->id)->exists());

        $this->changeStatus($this->owner, $quote, 'invalida')->assertSessionHasErrors('status');
    }

    public function test_company_never_gets_the_list_nor_the_status_route(): void
    {
        $this->requestQuote($this->companyAdmin);
        $quote = $this->quotes()->sole();

        $response = $this->actingAs($this->companyAdmin)->get(route('nr1.plano-de-acao', ['campanha' => $this->survey->id]))->assertOk();
        $plan = $response->viewData('page')['props']['section']['plan'];
        $this->assertNull($plan['quotes']);
        $this->assertStringNotContainsString('orcamentos', (string) json_encode($plan), 'nenhuma URL da lista da Talents');

        $this->changeStatus($this->companyAdmin, $quote, 'answered')->assertForbidden();
        $this->assertSame(Nr1Opportunity::STATUS_NEW, $quote->fresh()->status);
    }

    public function test_status_route_is_isolated_per_company_and_campaign(): void
    {
        $this->requestQuote($this->companyAdmin);
        $quote = $this->quotes()->sole();
        $other = Company::query()->create(['name' => 'Outra Empresa', 'is_active' => true]);

        $this->actingAs($this->owner)
            ->patch(route('admin.companies.surveys.action-plan-quotes.status', [$other->id, $this->survey->id, $quote->id]), ['status' => 'answered'])
            ->assertNotFound();
        $this->assertSame(Nr1Opportunity::STATUS_NEW, $quote->fresh()->status);
    }

    public function test_talents_unpublished_campaign_and_other_company_cannot_request(): void
    {
        // Talents não entra no portal da empresa (redirecionada), e nada é criado.
        $this->actingAs($this->owner)->post(route('client.surveys.action-plan.quote', $this->survey->id))->assertRedirect();
        $this->assertSame(0, $this->quotes()->count());

        // Campanha ainda não publicada: o gate recusa sem revelar a campanha.
        $this->survey->forceFill(['published_at' => null])->save();
        $this->requestQuote($this->companyAdmin)->assertNotFound();
        $this->survey->forceFill(['published_at' => now()])->save();

        // Usuário de outra empresa não pede pela campanha alheia.
        $other = Company::query()->create(['name' => 'Outra Empresa', 'is_active' => true]);
        $stranger = User::factory()->companyAdmin($other->id)->create();
        $this->assertContains($this->requestQuote($stranger)->status(), [403, 404]);

        $this->assertSame(0, $this->quotes()->count());
    }

    private function changeStatus(User $user, Nr1Opportunity $quote, string $status)
    {
        return $this->actingAs($user)
            ->from(route('nr1.plano-de-acao', ['empresa' => $this->company->id, 'campanha' => $this->survey->id]))
            ->patch(route('admin.companies.surveys.action-plan-quotes.status', [$this->company->id, $this->survey->id, $quote->id]), ['status' => $status]);
    }
}
