<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\AdminUserPermission;
use App\Models\Company;
use App\Models\CompanyNotice;
use App\Models\LandingInterestSubmission;
use App\Models\Nr1Opportunity;
use App\Models\Survey;
use App\Models\User;
use Database\Seeders\Nr1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * «Orçamentos solicitados» também em Leads: o mesmo modal e a mesma rota de status do Plano de ação do NR-1, com os
 * pedidos de TODAS as empresas (do mais recente ao mais antigo) e os detalhes de cada pedido. «Abrir lead» só
 * pré-preenche o formulário de novo lead: nada é criado no servidor. Só admin Talents com acesso a Empresas recebe a lista.
 */
class Nr1ActionPlanQuotesLeadsTest extends TestCase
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

    private function requestQuote(): Nr1Opportunity
    {
        $this->actingAs($this->companyAdmin)
            ->from(route('nr1.plano-de-acao', ['campanha' => $this->survey->id]))
            ->post(route('client.surveys.action-plan.quote', $this->survey->id));

        return Nr1Opportunity::query()->where('survey_id', $this->survey->id)->where('origin', Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE)->sole();
    }

    private function leadsOnlyAdmin(): User
    {
        $user = User::factory()->superAdmin()->create(['is_owner' => false]);
        AdminUserPermission::query()->create([
            'user_workspace_id' => $user->workspaces()->firstOrFail()->id,
            'module' => AdminPermissionModule::LandingInterest,
            'action' => PermissionAction::View,
        ]);

        return $user;
    }

    public function test_leads_lists_the_quotes_of_every_company_newest_first_with_the_details(): void
    {
        $quote = $this->requestQuote();
        // Pedido mais antigo de outra empresa: aparece também, depois do mais recente.
        $other = Company::query()->create(['name' => 'Outra Empresa', 'legal_name' => 'Outra Empresa Ltda', 'cnpj' => '11.444.777/0001-61', 'is_active' => true]);
        $otherSurvey = Survey::query()->create([
            'company_id' => $other->id, 'survey_template_id' => $this->survey->survey_template_id, 'title' => 'Campanha Outra',
            'public_token' => (string) Str::uuid(), 'status' => 'active', 'method_version_id' => $this->survey->method_version_id,
        ]);
        $older = Nr1Opportunity::query()->create([
            'company_id' => $other->id, 'survey_id' => $otherSurvey->id, 'origin' => Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE,
            'service_key' => Nr1Opportunity::ACTION_PLAN_QUOTE_SERVICE, 'need' => '- Fator: medida', 'status' => Nr1Opportunity::STATUS_NEW, 'last_activity_at' => now()->subDays(3),
        ]);
        $older->forceFill(['created_at' => now()->subDays(3)])->save();

        $this->actingAs($this->owner)->get(route('admin.landing-interest.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/LandingInterest/Index')
                ->where('actionPlanQuotes.open_count', 2)
                ->has('actionPlanQuotes.rows', 2)
                ->where('actionPlanQuotes.rows.0.id', $quote->id)
                ->where('actionPlanQuotes.rows.1.id', $older->id)
                ->where('actionPlanQuotes.rows.1.company', 'Outra Empresa')
                // A mesma rota de status do NR-1.
                ->where('actionPlanQuotes.rows.0.url', route('admin.companies.surveys.action-plan-quotes.status', [$this->company->id, $this->survey->id, $quote->id]))
                ->where('actionPlanQuotes.rows.0.details.company.cnpj', $this->company->cnpj)
                ->where('actionPlanQuotes.rows.0.details.company.legal_name', $this->company->fresh()->legal_name)
                ->where('actionPlanQuotes.rows.0.details.requester.name', 'Demo RH')
                ->where('actionPlanQuotes.rows.0.details.requester.email', 'demo-rh@demo-nr1.local')
                ->where('actionPlanQuotes.rows.0.details.survey.title', 'Campanha 2026')
                ->where('actionPlanQuotes.rows.0.details.survey.url', fn ($url) => str_contains((string) $url, '/nr1/plano-de-acao') && str_contains((string) $url, 'campanha='.$this->survey->id))
                ->where('actionPlanQuotes.rows.0.details.measures', fn ($measures) => count($measures) > 0 && collect($measures)->every(fn ($m) => filled($m['factor']) && array_key_exists('band', $m)))
                ->where('actionPlanQuotes.rows.0.details.lead.name', 'Demo RH')
                ->where('actionPlanQuotes.rows.0.details.lead.email', 'demo-rh@demo-nr1.local')
                ->where('actionPlanQuotes.rows.0.details.lead.message', 'Orçamento das medidas do plano de ação — campanha «Campanha 2026»'));
    }

    public function test_opening_leads_with_quotes_creates_no_lead(): void
    {
        $this->requestQuote();
        $before = LandingInterestSubmission::query()->count();

        $this->actingAs($this->owner)->get(route('admin.landing-interest.index'))->assertOk();

        $this->assertSame($before, LandingInterestSubmission::query()->count(), '«Abrir lead» só pré-preenche o formulário.');
    }

    public function test_status_changes_from_leads_through_the_same_route(): void
    {
        $quote = $this->requestQuote();

        $this->actingAs($this->owner)
            ->from(route('admin.landing-interest.index'))
            ->patch(route('admin.companies.surveys.action-plan-quotes.status', [$this->company->id, $this->survey->id, $quote->id]), ['status' => 'answered'])
            ->assertRedirect(route('admin.landing-interest.index'))
            ->assertSessionHas('success', 'Situação do orçamento atualizada.');
        $this->assertSame('answered', $quote->fresh()->quoteStatus());
    }

    public function test_only_talents_admins_with_companies_access_get_the_list(): void
    {
        $this->requestQuote();

        // Admin só com Leads (sem Empresas): a tela abre, mas a lista nem chega (o pedido traz contato de quem pediu).
        $leadsOnly = $this->leadsOnlyAdmin();
        $this->actingAs($leadsOnly)->get(route('admin.landing-interest.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('actionPlanQuotes', null));

        // Empresa não abre Leads.
        $this->actingAs($this->companyAdmin)->get(route('admin.landing-interest.index'))->assertForbidden();
    }
}
