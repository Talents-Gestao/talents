<?php

namespace Tests\Feature\Client;

use App\Models\Company;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Survey;
use App\Models\SurveyTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Criação de campanha NR-1 pelo portal da empresa: comportamento que a ação compartilhada com o admin não pode mudar. */
class PortalSurveyCreationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private SurveyTemplate $template;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->companyWithNr1();
        $this->template = $this->templateFor($this->company, 'Mapeamento próprio');
        $this->admin = User::factory()->companyAdmin($this->company->id)->create();
    }

    public function test_creates_the_campaign_with_the_default_values(): void
    {
        $this->travelTo(now()->startOfSecond());

        $response = $this->actingAs($this->admin)->post(route('client.surveys.store'), [
            'survey_template_id' => $this->template->id,
            'title' => 'Campanha 2027',
        ]);

        $survey = Survey::query()->sole();
        $response->assertRedirect(route('client.surveys.show', $survey))->assertSessionHas('success', 'Campanha criada.');
        $this->assertSame($this->company->id, $survey->company_id);
        $this->assertSame($this->template->id, $survey->survey_template_id);
        $this->assertSame('active', $survey->status);
        $this->assertSame(5, $survey->min_group_size);
        $this->assertTrue((bool) $survey->requires_publication);
        $this->assertTrue($survey->starts_at->equalTo(now()));
        $this->assertTrue($survey->ends_at->equalTo(now()->addMonth()));
        $this->assertNotEmpty($survey->public_token);
    }

    public function test_keeps_the_informed_dates_status_and_minimum_group(): void
    {
        $this->actingAs($this->admin)->post(route('client.surveys.store'), [
            'survey_template_id' => $this->template->id,
            'title' => 'Rascunho',
            'starts_at' => '2027-03-01 08:00:00',
            'ends_at' => '2027-03-31 18:00:00',
            'status' => 'draft',
            'min_group_size' => 8,
        ])->assertSessionHasNoErrors();

        $survey = Survey::query()->sole();
        $this->assertSame(['2027-03-01 08:00', '2027-03-31 18:00', 'draft', 8], [
            $survey->starts_at->format('Y-m-d H:i'), $survey->ends_at->format('Y-m-d H:i'), $survey->status, $survey->min_group_size,
        ]);
    }

    public function test_validates_the_same_fields(): void
    {
        $this->actingAs($this->admin)->post(route('client.surveys.store'), [
            'starts_at' => '2027-03-10', 'ends_at' => '2027-03-01', 'status' => 'outro', 'min_group_size' => 4,
        ])->assertSessionHasErrors(['survey_template_id', 'title', 'ends_at', 'status', 'min_group_size']);

        $this->assertSame(0, Survey::query()->count());
    }

    public function test_refuses_a_template_of_another_company(): void
    {
        $foreign = $this->templateFor($this->companyWithNr1(), 'De outra empresa');

        $this->actingAs($this->admin)->post(route('client.surveys.store'), [
            'survey_template_id' => $foreign->id, 'title' => 'Invasão',
        ])->assertNotFound();

        $this->assertSame(0, Survey::query()->count());
    }

    public function test_user_without_the_module_permission_cannot_create(): void
    {
        $user = User::factory()->companyUser($this->company->id)->create();

        $this->actingAs($user)->post(route('client.surveys.store'), [
            'survey_template_id' => $this->template->id, 'title' => 'Sem permissão',
        ])->assertForbidden();
    }

    public function test_form_lists_only_the_active_templates_of_the_company(): void
    {
        $this->templateFor($this->companyWithNr1(), 'De outra empresa');
        $inactive = $this->templateFor($this->company, 'Inativo');
        $inactive->update(['is_active' => false]);

        $this->actingAs($this->admin)->get(route('client.surveys.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Client/Surveys/Create')
                ->has('templates', 1)->where('templates.0.id', $this->template->id)->where('defaultTemplateId', null));
    }

    private function companyWithNr1(): Company
    {
        $company = Company::query()->create(['name' => 'Empresa '.Str::random(5), 'is_active' => true]);
        $company->departments()->create(['name' => 'Operação']);
        $module = Module::query()->firstOrCreate(['key' => Module::KEY_NR1], ['name' => 'NR-1']);
        $plan = Plan::query()->create(['name' => 'Assinatura '.Str::random(5), 'slug' => Str::random(8), 'is_active' => true]);
        $plan->modules()->sync([$module->id]);
        Subscription::query()->create(['company_id' => $company->id, 'plan_id' => $plan->id, 'starts_at' => now(), 'ends_at' => now()->addYear(), 'status' => 'active']);

        return $company;
    }

    private function templateFor(Company $company, string $title): SurveyTemplate
    {
        $template = SurveyTemplate::query()->create(['title' => $title, 'is_active' => true]);
        $template->companies()->attach($company->id);

        return $template;
    }
}
