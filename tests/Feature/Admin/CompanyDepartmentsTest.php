<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\Department;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Support\Companies\CompanyDepartments;
use App\Support\Nr1Shell\Nr1CampaignStart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Setores da empresa: a campanha NR-1 exige ao menos um setor ativo (regra única em CreateSurveyCampaign) e o admin
 * gerencia os setores no cadastro e na edição da empresa (remover só sem vínculo; com vínculo, desativar).
 */
class CompanyDepartmentsTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_campaign_needs_an_active_department_in_the_portal_and_in_the_admin(): void
    {
        $f = $this->createSurveyFixture();
        $f->company->update(['nr1_access' => true]);
        $f->company->surveyTemplates()->syncWithoutDetaching([$f->template->id]);
        $admin = User::factory()->companyAdmin($f->company->id)->create();
        $payload = ['survey_template_id' => $f->template->id, 'title' => 'Sem setor', 'status' => 'active', 'min_group_size' => 5];
        $before = $f->company->surveys()->count();

        $this->actingAs($admin)->get(route('client.surveys.create'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('hasDepartments', false));
        $this->actingAs($admin)->post(route('client.surveys.store'), $payload)
            ->assertSessionHasErrors(['departments' => CompanyDepartments::REQUIRED_FOR_SURVEY]);

        // Setor desativado não conta.
        $inactive = $f->company->departments()->create(['name' => 'Antigo', 'is_active' => false]);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->actingAsMfa($owner)->post(route('admin.companies.campaigns.store', $f->company), $payload)
            ->assertSessionHasErrors('departments');
        $card = collect(Nr1CampaignStart::companies())->firstWhere('id', $f->company->id);
        $this->assertTrue($card['noDepartments']);
        $this->assertNull($card['href']);
        $this->assertSame($before, $f->company->surveys()->count());

        $inactive->update(['is_active' => true]);
        $this->actingAs($admin)->post(route('client.surveys.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($before + 1, $f->company->surveys()->count());
    }

    public function test_campaign_picker_registers_departments_in_json_and_releases_the_company(): void
    {
        $f = $this->createSurveyFixture();
        $f->company->update(['nr1_access' => true]);
        $f->company->surveyTemplates()->syncWithoutDetaching([$f->template->id]);
        $f->company->departments()->update(['is_active' => false]);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $card = fn () => collect($this->actingAsMfa($owner)->getJson(route('nr1.campaign-companies'))->assertOk()->json('companies'))
            ->firstWhere('id', $f->company->id);

        // Sem setor: o item traz o atalho JSON e continua sem link de criação.
        $this->assertTrue($card()['noDepartments']);
        $this->assertNull($card()['href']);
        $this->assertSame(route('admin.companies.departments.index', $f->company), $card()['departmentsApi']);
        $this->actingAsMfa($owner)->getJson($card()['departmentsApi'])->assertOk()->assertJsonMissing(['is_active' => true]);

        $this->actingAsMfa($owner)->postJson(route('admin.companies.departments.store', $f->company), ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAsMfa($owner)->postJson(route('admin.companies.departments.store', $f->company), ['name' => 'Produção'])
            ->assertOk()->assertJsonPath('message', 'Setor cadastrado.')->assertJsonFragment(['name' => 'Produção', 'is_active' => true]);

        // Com setor ativo, a empresa fica liberada para criar a pesquisa.
        $this->assertFalse($card()['noDepartments']);
        $this->assertSame(route('admin.companies.campaigns.create', $f->company), $card()['href']);

        // Sem permissão de editar empresas, o JSON é recusado.
        $viewer = User::factory()->superAdmin()->mfaVerified()->create();
        $this->actingAsMfa($viewer)->getJson(route('admin.companies.departments.index', $f->company))->assertForbidden();
    }

    public function test_admin_manages_departments_with_the_same_rules(): void
    {
        $company = Company::query()->create(['name' => 'Empresa A', 'is_active' => true]);
        $other = Company::query()->create(['name' => 'Empresa B', 'is_active' => true]);
        $foreign = $other->departments()->create(['name' => 'Financeiro']);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->post(route('admin.companies.departments.store', $company), ['name' => '  Operação '])->assertSessionHasNoErrors();
        $this->actingAsMfa($owner)->post(route('admin.companies.departments.store', $company), ['name' => 'Operação'])->assertSessionHasErrors('name');
        $this->actingAsMfa($owner)->post(route('admin.companies.departments.store', $company), ['name' => ''])->assertSessionHasErrors('name');
        // O mesmo nome em outra empresa é permitido.
        $this->actingAsMfa($owner)->post(route('admin.companies.departments.store', $company), ['name' => 'Financeiro'])->assertSessionHasNoErrors();

        $ops = $company->departments()->where('name', 'Operação')->sole();
        $this->actingAsMfa($owner)->patch(route('admin.companies.departments.update', [$company, $ops]), ['name' => 'Operações'])->assertSessionHasNoErrors();
        $this->assertSame('Operações', $ops->fresh()->name);

        // Setor de outra empresa pela rota desta: 404.
        $this->actingAsMfa($owner)->delete(route('admin.companies.departments.destroy', [$company, $foreign]))->assertNotFound();

        // Com resposta vinculada: desativa; sem vínculo: remove.
        $f = $this->createSurveyFixture();
        $used = $f->company->departments()->create(['name' => 'Usado']);
        SurveyResponse::query()->create(['survey_id' => $f->survey->id, 'session_token' => (string) Str::uuid(), 'department_id' => $used->id, 'completed_at' => now()]);
        $this->actingAsMfa($owner)->delete(route('admin.companies.departments.destroy', [$f->company, $used]))->assertSessionHasNoErrors();
        $this->assertFalse($used->fresh()->is_active);
        $this->actingAsMfa($owner)->delete(route('admin.companies.departments.destroy', [$company, $ops]))->assertSessionHasNoErrors();
        $this->assertNull(Department::query()->find($ops->id));

        $this->actingAsMfa($owner)->get(route('admin.companies.edit', ['company' => $f->company, 'setores' => 1]))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('openDepartments', true)->where('departments.0.name', 'Usado')->where('departments.0.is_active', false));

        // Usuário da empresa não usa as rotas do admin.
        $companyAdmin = User::factory()->companyAdmin($company->id)->create();
        $this->actingAs($companyAdmin)->post(route('admin.companies.departments.store', $company), ['name' => 'X'])->assertForbidden();
    }

    public function test_new_company_saves_the_typed_departments_in_both_tenants(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->actingAsMfa($owner)->post(route('admin.companies.store'), [
            'name' => 'Com setores', 'contact_email' => 'setores@exemplo.test', 'modules' => ['nr1' => true],
            'departments' => ['Operação', 'Administrativo'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Administrativo', 'Operação'], Company::query()->where('name', 'Com setores')->sole()->departments()->orderBy('name')->pluck('name')->all());

        $this->actingAsMfa($owner)->post(route('admin.companies.store'), [
            'name' => 'Repetidos', 'contact_email' => 'rep@exemplo.test', 'modules' => ['nr1' => true],
            'departments' => ['Operação', 'operação'],
        ])->assertSessionHasErrors('departments.1');

        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/companies', [
            'name' => 'Setores PASSEG', 'contact_email' => 'passeg-setores@exemplo.test', 'modules' => ['nr1' => true],
            'departments' => ['Campo'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Campo'], $this->inPasseg(
            fn () => Company::query()->where('name', 'Setores PASSEG')->sole()->departments()->pluck('name')->all(),
        ));
    }
}
