<?php

namespace Tests\Feature\Admin;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\Survey;
use App\Models\SurveyTemplate;
use App\Models\User;
use App\Support\Nr1Shell\Nr1CampaignStart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/** «Criar nova pesquisa» no admin: empresas elegíveis, permissão, inquilino, modelo e destino depois de criar. */
class CompanyCampaignCreationTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_list_has_only_eligible_companies_and_flags_template_and_active_campaign(): void
    {
        $plain = $this->company('Alfa');
        $this->template($plain);
        $running = $this->company('Beta');
        $this->campaign($running, $this->template($running), 'active');
        $over = $this->company('Gama');
        $this->campaign($over, $this->template($over), 'closed');
        $noTemplate = $this->company('Delta');
        $this->template($noTemplate)->update(['is_active' => false]);
        $this->template($this->company('Inativa', active: false));
        $this->template($this->company('Sem NR-1', nr1: false));

        $list = collect(Nr1CampaignStart::companies());

        $this->assertSame(['Alfa', 'Beta', 'Delta', 'Gama'], $list->pluck('name')->all());
        $byName = $list->keyBy('name');
        $this->assertSame([0, false], [$byName['Alfa']['campaigns'], $byName['Alfa']['activeCampaign']]);
        $this->assertSame([1, true], [$byName['Beta']['campaigns'], $byName['Beta']['activeCampaign']]);
        $this->assertSame([1, false], [$byName['Gama']['campaigns'], $byName['Gama']['activeCampaign']]);
        $this->assertNull($byName['Delta']['href']);
        // Campanha ativa não bloqueia: mais de uma é permitida.
        $this->assertSame(route('admin.companies.campaigns.create', $running), $byName['Beta']['href']);
    }

    public function test_picker_loads_the_list_only_for_who_may_manage_campaigns(): void
    {
        $this->template($this->company('Alfa'));

        $this->actingAsMfa($this->owner)->get(route('nr1.empresas'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canCreateCampaign', true));
        $this->actingAsMfa($this->owner)->getJson(route('nr1.campaign-companies'))->assertOk()
            ->assertJsonCount(1, 'companies')->assertJsonPath('companies.0.name', 'Alfa');

        $viewer = $this->adminWith([PermissionAction::View, PermissionAction::Create, PermissionAction::Edit]);
        $this->actingAsMfa($viewer)->get(route('nr1.empresas'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canCreateCampaign', false));
        $this->actingAsMfa($viewer)->getJson(route('nr1.campaign-companies'))->assertForbidden();

        $companyAdmin = User::factory()->companyAdmin(Company::query()->value('id'))->create();
        $this->actingAs($companyAdmin)->getJson(route('nr1.campaign-companies'))->assertForbidden();
    }

    public function test_only_the_delete_permission_opens_and_creates(): void
    {
        $company = $this->company('Alfa');
        $template = $this->template($company);

        $viewer = $this->adminWith([PermissionAction::View, PermissionAction::Create, PermissionAction::Edit]);
        $this->actingAsMfa($viewer)->get(route('admin.companies.campaigns.create', $company))->assertForbidden();
        $this->actingAsMfa($viewer)->post(route('admin.companies.campaigns.store', $company), $this->payload($template))->assertForbidden();
        $this->assertSame(0, Survey::query()->count());

        $manager = $this->adminWith([PermissionAction::View, PermissionAction::Delete]);
        $this->actingAsMfa($manager)->get(route('admin.companies.campaigns.create', $company))->assertOk();
        $this->actingAsMfa($manager)->post(route('admin.companies.campaigns.store', $company), $this->payload($template))->assertRedirect();
        $this->assertSame(1, Survey::query()->count());

        $companyAdmin = User::factory()->companyAdmin($company->id)->create();
        $this->actingAs($companyAdmin)->post(route('admin.companies.campaigns.store', $company), $this->payload($template))->assertForbidden();
    }

    public function test_creates_with_the_portal_rules_and_opens_the_campaign_panel(): void
    {
        $company = $this->company('Alfa');
        $template = $this->template($company);

        $this->actingAsMfa($this->owner)->get(route('admin.companies.campaigns.create', $company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Campaigns/Create')->has('templates', 1));

        $response = $this->actingAsMfa($this->owner)->post(route('admin.companies.campaigns.store', $company), $this->payload($template));

        $survey = Survey::query()->sole();
        $response->assertRedirect(route('nr1.visao-geral', ['empresa' => $company->id, 'campanha' => $survey->id]));
        $this->assertSame([$company->id, 'active', 5, true], [$survey->company_id, $survey->status, $survey->min_group_size, (bool) $survey->requires_publication]);
        $this->actingAsMfa($this->owner)->get($response->headers->get('Location'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('context.company.id', $company->id)->where('context.survey.id', $survey->id));

        $this->actingAsMfa($this->owner)->post(route('admin.companies.campaigns.store', $company), [])
            ->assertSessionHasErrors(['survey_template_id', 'title']);
    }

    public function test_ineligible_company_is_refused_by_direct_url(): void
    {
        foreach (['inativa' => $this->company('Inativa', active: false), 'sem NR-1' => $this->company('Sem NR-1', nr1: false)] as $case => $company) {
            $template = $this->template($company);
            $this->actingAsMfa($this->owner)->get(route('admin.companies.campaigns.create', $company))->assertForbidden();
            $this->actingAsMfa($this->owner)->post(route('admin.companies.campaigns.store', $company), $this->payload($template))->assertForbidden();
            $this->assertSame(0, Survey::query()->count(), $case);
        }
    }

    public function test_template_of_another_company_or_inactive_is_refused(): void
    {
        $company = $this->company('Alfa');
        $this->template($company);
        $foreign = $this->template($this->company('Beta'));
        $inactive = $this->template($company);
        $inactive->update(['is_active' => false]);

        foreach ([$foreign, $inactive] as $template) {
            $this->actingAsMfa($this->owner)->post(route('admin.companies.campaigns.store', $company), $this->payload($template))->assertNotFound();
        }
        $this->assertSame(0, Survey::query()->count());
    }

    public function test_company_without_template_does_not_open_an_empty_form(): void
    {
        $company = $this->company('Alfa');

        $this->actingAsMfa($this->owner)->get(route('admin.companies.campaigns.create', $company))
            ->assertRedirect(route('nr1.empresas'))->assertSessionHas('error');
    }

    public function test_passeg_lists_and_creates_only_for_its_own_companies(): void
    {
        $talentsCompany = $this->company('Da Talents');
        $talentsTemplate = $this->template($talentsCompany);
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        [$company, $template] = $this->inPasseg(function () {
            $company = $this->company('Da PASSEG');

            return [$company, $this->template($company)];
        });

        $this->assertSame(['Da PASSEG'], $this->inPasseg(fn () => array_column(Nr1CampaignStart::companies(), 'name')));
        $this->assertSame(['Da Talents'], array_column(Nr1CampaignStart::companies(), 'name'));

        $this->actingAsMfa($owner)->get("/passeg/admin/companies/{$talentsCompany->id}/campanhas/criar")->assertNotFound();
        $this->actingAsMfa($owner)->post("/passeg/admin/companies/{$talentsCompany->id}/campanhas/criar", $this->payload($talentsTemplate))->assertNotFound();
        $this->actingAsMfa($owner)->post("/passeg/admin/companies/{$company->id}/campanhas/criar", $this->payload($talentsTemplate))->assertSessionDoesntHaveErrors('title');
        $this->assertSame(0, $this->inPasseg(fn () => Survey::query()->count()));

        $response = $this->actingAsMfa($owner)->post("/passeg/admin/companies/{$company->id}/campanhas/criar", $this->payload($template));
        $survey = $this->inPasseg(fn () => Survey::query()->sole());
        $this->assertStringContainsString("/passeg/nr1/visao-geral?empresa={$company->id}&campanha={$survey->id}", (string) $response->headers->get('Location'));
    }

    private function company(string $name, bool $active = true, bool $nr1 = true): Company
    {
        $company = Company::query()->create(['name' => $name, 'is_active' => $active, 'nr1_access' => $nr1]);
        // A campanha NR-1 exige ao menos um setor ativo.
        $company->departments()->create(['name' => 'Operação']);

        return $company;
    }

    private function template(Company $company): SurveyTemplate
    {
        $template = SurveyTemplate::query()->create(['title' => 'Mapeamento '.Str::random(6), 'is_active' => true]);
        $template->companies()->attach($company->id);

        return $template;
    }

    private function campaign(Company $company, SurveyTemplate $template, string $status): void
    {
        Survey::query()->create([
            'company_id' => $company->id, 'survey_template_id' => $template->id, 'title' => 'Campanha',
            'public_token' => (string) Str::uuid(), 'status' => $status, 'starts_at' => now(), 'ends_at' => now()->addMonth(),
        ]);
    }

    /** @param list<PermissionAction> $actions permissões do módulo Empresas */
    private function adminWith(array $actions): User
    {
        $user = User::factory()->superAdmin()->mfaVerified()->create(['is_owner' => false]);
        app(SyncAdminUserPermissions::class)->execute(
            $user->talentsWorkspace(),
            array_map(fn (PermissionAction $action) => ['module' => AdminPermissionModule::Companies->value, 'action' => $action->value], $actions),
        );

        return $user->fresh();
    }

    /** @return array<string, mixed> */
    private function payload(SurveyTemplate $template): array
    {
        return ['survey_template_id' => $template->id, 'title' => 'Campanha 2027'];
    }
}
