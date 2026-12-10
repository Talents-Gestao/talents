<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Companies\CompanyModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCompanyModules;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/** Módulos por empresa na ficha (PRD 2.4): edição, cadastro e inquilino PASSEG. */
class CompanyModulesTest extends TestCase
{
    use BuildsCompanyModules;
    use RefreshDatabase;
    use UsesPassegTenant;

    // ---- Edição e cadastro ------------------------------------------------------------------------------------------

    public function test_saving_without_changes_keeps_every_effective_state(): void
    {
        $plan = $this->plan(['nr1', 'calendario_estrategico', 'ferias']);
        $company = $this->company($plan, ['tasks_access' => true, 'feedbacks_access' => false]);
        $before = $this->effective($company);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $modules = null;
        $this->actingAsMfa($owner)->get(route('admin.companies.edit', $company))->assertOk()
            ->assertInertia(function (Assert $page) use (&$modules, $plan) {
                $page->has('moduleOptions', 11)->where("planModules.{$plan->id}", fn ($keys) => count($keys) === 3);
                $modules = $page->toArray()['props']['modules'];
            });

        $this->actingAsMfa($owner)->put(route('admin.companies.update', $company), [
            'name' => $company->name, 'is_active' => true, 'plan_id' => $plan->id, 'modules' => $modules,
        ])->assertSessionHasNoErrors();

        $this->assertSame($before, $this->effective($company));
    }

    public function test_removing_the_subscription_keeps_exactly_what_was_marked(): void
    {
        $plan = $this->plan(['nr1', 'tarefas']);
        $company = $this->company($plan);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $marked = ['nr1' => false, 'tarefas' => true] + CompanyModuleAccess::state($company);

        $this->actingAsMfa($owner)->put(route('admin.companies.update', $company), [
            'name' => $company->name, 'is_active' => true, 'plan_id' => null, 'modules' => $marked,
        ])->assertSessionHasNoErrors();

        $this->assertNull($company->fresh()->activeSubscription());
        $this->assertEquals($marked, CompanyModuleAccess::state($company->fresh()));
    }

    public function test_changing_the_plan_or_its_modules_does_not_change_the_company_by_itself(): void
    {
        $nr1 = $this->plan(['nr1']);
        $everything = $this->plan(array_keys(CompanyModuleAccess::MODULES));
        $company = $this->company($nr1);
        $company->update(CompanyModuleAccess::columnsForUpdate(CompanyModuleAccess::state($company)));
        $before = $this->effective($company);

        Subscription::query()->where('company_id', $company->id)->update(['plan_id' => $everything->id]);
        $this->assertSame($before, $this->effective($company));

        $nr1->modules()->sync([]);
        Subscription::query()->where('company_id', $company->id)->update(['plan_id' => $nr1->id]);
        $this->assertSame($before, $this->effective($company));
    }

    public function test_new_company_takes_the_marked_modules_or_those_of_the_plan(): void
    {
        $plan = $this->plan(['nr1', 'tarefas']);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->post(route('admin.companies.store'), [
            'name' => 'Marcada', 'contact_email' => 'marcada@exemplo.test', 'plan_id' => $plan->id,
            'modules' => ['nr1' => true, 'tarefas' => false, 'rhid' => true],
        ])->assertSessionHasNoErrors();
        $marked = Company::query()->where('name', 'Marcada')->sole();
        $this->assertSame([true, false, true], [$marked->nr1_access, $marked->tasks_access, $marked->rhid_access]);
        $this->assertTrue($marked->feedbacks_access, 'Feedbacks internos nasce marcado.');

        $this->actingAsMfa($owner)->post(route('admin.companies.store'), [
            'name' => 'Pelo plano', 'contact_email' => 'plano@exemplo.test', 'plan_id' => $plan->id,
        ])->assertSessionHasNoErrors();
        $byPlan = Company::query()->where('name', 'Pelo plano')->sole();
        $this->assertSame([true, true, false, true], [$byPlan->nr1_access, $byPlan->tasks_access, $byPlan->rhid_access, $byPlan->feedbacks_access]);
    }

    // ---- PASSEG -----------------------------------------------------------------------------------------------------

    public function test_passeg_offers_only_nr1_and_the_server_ignores_the_rest(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($owner)->get('/passeg/admin/companies/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('moduleOptions', 1)
                ->where('moduleOptions.0.key', 'nr1')
                ->where('modules', ['nr1' => true]));

        $everything = array_fill_keys(array_keys(CompanyModuleAccess::MODULES), true);
        $this->actingAsMfa($owner)->post('/passeg/admin/companies', [
            'name' => 'Cliente PASSEG', 'contact_email' => 'cliente@exemplo.test', 'modules' => $everything,
        ])->assertSessionHasNoErrors();

        $company = $this->inPasseg(fn () => Company::query()->where('name', 'Cliente PASSEG')->sole());
        $expected = ['nr1' => true] + array_fill_keys(array_keys(CompanyModuleAccess::MODULES), false);
        $this->assertSame($expected, $this->inPasseg(fn () => $this->effective($company)));

        $this->actingAsMfa($owner)->put("/passeg/admin/companies/{$company->id}", [
            'name' => 'Cliente PASSEG', 'is_active' => true, 'modules' => ['nr1' => false] + $everything,
        ])->assertSessionHasNoErrors();
        $this->assertSame(array_fill_keys(array_keys(CompanyModuleAccess::MODULES), false), $this->inPasseg(fn () => $this->effective($company)));
    }
}
