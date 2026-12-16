<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyModuleAccess;
use App\Support\Nr1Shell\Nr1ShellCompanyPicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Marcação visual «Cliente PASSEG»: organização interna da equipe da Talents. A cor e o selo vêm só de
 * `companies.is_passeg_client`; nada muda para o /passeg, o portal da empresa nem o acesso.
 */
class CompanyPassegMarkTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    private function payload(Company $company, array $extra = []): array
    {
        return array_merge([
            'name' => $company->name,
            'is_active' => true,
            'modules' => CompanyModuleAccess::state($company),
        ], $extra);
    }

    public function test_only_the_talents_team_marks_and_it_defaults_to_unmarked(): void
    {
        $company = Company::query()->create(['is_active' => true, 'name' => 'Empresa A']);
        $this->assertFalse($company->fresh()->is_passeg_client);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.edit', $company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canMarkPasseg', true)->where('passegClient', false)
                ->missing('company.is_passeg_client'));

        $this->actingAsMfa($owner)->put(route('admin.companies.update', $company), $this->payload($company, ['is_passeg_client' => true]))
            ->assertRedirect();
        $this->assertTrue($company->fresh()->is_passeg_client);

        $this->actingAsMfa($owner)->put(route('admin.companies.update', $company), $this->payload($company, ['is_passeg_client' => false]))
            ->assertRedirect();
        $this->assertFalse($company->fresh()->is_passeg_client);
    }

    public function test_list_and_filter_follow_the_mark_not_the_name_or_tenant(): void
    {
        $marked = Company::query()->create(['is_active' => true, 'name' => 'Marcada Ltda', 'is_passeg_client' => true]);
        $plain = Company::query()->create(['is_active' => true, 'name' => 'PASSEG Nome Enganoso']);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('companies.data', fn ($rows) => collect($rows)
                ->every(fn ($row) => $row['passeg_client'] === ($row['id'] === $marked->id))));

        $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'passeg']))
            ->assertSee('Marcada Ltda')->assertDontSee('PASSEG Nome Enganoso');
        $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'talents']))
            ->assertSee('PASSEG Nome Enganoso')->assertDontSee('Marcada Ltda');
    }

    public function test_nr1_cards_and_modal_use_the_mark_and_passeg_admin_sees_no_color(): void
    {
        // O seletor lista empresas com campanha.
        $marked = $this->createSurveyFixture(['title' => 'Campanha A'])->company;
        $marked->update(['is_passeg_client' => true]);
        $plain = $this->createSurveyFixture(['title' => 'Campanha B'])->company;
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->actingAs($owner);

        $cards = collect(Nr1ShellCompanyPicker::cardsFor($owner));
        $this->assertSame('passeg', $cards->firstWhere('id', $marked->id)['origin']['key']);
        $this->assertSame('talents', $cards->firstWhere('id', $plain->id)['origin']['key']);

        // Cadastro feito no /passeg não aparece na Talents, nem com o filtro PASSEG: a marcação é só visual.
        $this->inPasseg(fn () => Company::query()->create(['is_active' => true, 'name' => 'Da PASSEG']));
        $this->actingAsMfa($owner)->get(route('admin.companies.index', ['origem' => 'passeg']))->assertDontSee('Da PASSEG');
        $this->assertNotContains('Da PASSEG', array_column(Nr1ShellCompanyPicker::cardsFor($owner), 'name'));
    }

    public function test_marked_company_opens_the_full_company_page_like_any_talents_client(): void
    {
        $marked = Company::query()->create(['is_active' => true, 'name' => 'Marcada Ltda', 'is_passeg_client' => true]);
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.companies.show', $marked))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Show')
                ->where('company.id', $marked->id)
                ->where('passegClient', true));
        $this->actingAsMfa($owner)->get(route('admin.companies.edit', $marked))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Companies/Edit'));
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())->contains(
            fn ($route) => str_contains($route->uri(), 'clientes-externos'),
        ));
    }

    public function test_company_users_and_passeg_never_get_the_mark_in_payloads(): void
    {
        $company = Company::query()->create(['is_active' => true, 'name' => 'Marcada Ltda', 'is_passeg_client' => true]);
        $companyAdmin = User::factory()->companyAdmin($company->id)->create();

        // Quem não é da equipe da Talents não grava a marcação nem a vê.
        $this->actingAs($companyAdmin);
        $this->assertSame([], array_filter(Nr1ShellCompanyPicker::cardsFor($companyAdmin), fn ($card) => isset($card['origin'])));
        $this->assertArrayNotHasKey('is_passeg_client', $company->fresh()->toArray());

        $passegAdmin = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $this->inPasseg(function () use ($passegAdmin) {
            $this->actingAs($passegAdmin);
            $this->assertSame([], array_filter(Nr1ShellCompanyPicker::cardsFor($passegAdmin), fn ($card) => isset($card['origin'])));
        });
    }
}
