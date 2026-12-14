<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Enums\AdminPermissionModule;
use App\Enums\DreGroup;
use App\Enums\PermissionAction;
use App\Enums\UserRole;
use App\Models\AdminUserPermission;
use App\Models\Company;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Acesso ao DRE: todo Administrador Talents (o perfil já inclui o DRE, sem concessão); empresa cliente 403; sem sessão vai ao login; na PASSEG as rotas não existem (404) e os dados não se misturam.
 */
class DreAccessTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    /** @param list<array{0: string, 1: string}> $grants */
    private function adminWith(array $grants): User
    {
        $user = User::factory()->superAdmin()->mfaVerified()->create(['is_owner' => false]);
        $workspaceId = $user->workspaces()->firstOrFail()->id;
        foreach ($grants as [$module, $action]) {
            AdminUserPermission::query()->create(['user_workspace_id' => $workspaceId, 'module' => $module, 'action' => $action]);
        }

        return $user;
    }

    private function account(): DreAccount
    {
        return DreAccount::query()->create(['group' => DreGroup::Costs, 'name' => 'Equipe de entrega']);
    }

    private function entriesPayload(DreAccount $account): array
    {
        return ['year' => 2026, 'entries' => [['account_id' => $account->id, 'month' => 1, 'value' => '10,00']]];
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/admin/dre')->assertRedirect();
        $this->assertStringContainsString('login', (string) $this->get('/admin/dre/exportar/pdf')->headers->get('Location'));
        $this->put('/admin/dre/lancamentos', [])->assertRedirect();
    }

    public function test_company_users_are_refused(): void
    {
        $company = Company::query()->create(['name' => 'Cliente', 'is_active' => true]);
        $admin = User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id]);
        $user = User::factory()->companyUser($company->id)->mfaVerified()->create(['company_id' => $company->id]);
        $account = $this->account();

        foreach ([$admin, $user] as $who) {
            $this->actingAsMfa($who)->get('/admin/dre')->assertForbidden();
            $this->actingAsMfa($who)->put('/admin/dre/lancamentos', $this->entriesPayload($account))->assertForbidden();
        }
        $this->assertSame(0, DreEntry::query()->count());
    }

    public function test_every_talents_administrator_has_full_access_without_any_grant(): void
    {
        $member = $this->adminWith([]);

        $this->actingAsMfa($member)->get('/admin/dre')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('can', ['edit' => true, 'validate' => true])
            ->where('auth.user.admin_permissions.financeiro_dre', ['view', 'create', 'edit', 'delete', 'validate']));

        $this->actingAsMfa($member)->post('/admin/dre/plano-padrao')->assertSessionHas('success');
        $this->actingAsMfa($member)->post('/admin/dre/contas', ['group' => 'costs', 'name' => 'Viagens'])->assertSessionHas('success');
        $account = DreAccount::query()->where('name', 'Viagens')->firstOrFail();
        $this->actingAsMfa($member)->from('/admin/dre')
            ->put('/admin/dre/lancamentos', $this->entriesPayload($account))->assertSessionHas('success');
        $this->assertSame(1_000, DreEntry::query()->value('amount_cents'));

        $this->actingAsMfa($member)->post('/admin/dre/meses/2026/1/fechar')->assertSessionHas('success');
        $this->actingAsMfa($member)->post('/admin/dre/meses/2026/1/reabrir', ['reason' => 'Ajuste de um lançamento'])
            ->assertSessionHas('success');

        $this->actingAsMfa($member)->get('/admin/dre/exportar/pdf?modo=month&ano=2026&mes=1')->assertOk();
        $this->actingAsMfa($member)->get('/admin/dre/exportar/excel?modo=month&ano=2026&mes=1')->assertOk();

        // Derivado do perfil: nada é gravado na matriz.
        $this->assertSame(0, AdminUserPermission::query()->count());
    }

    public function test_inactive_team_member_is_refused(): void
    {
        $member = $this->adminWith([]);
        $member->workspaces()->update(['is_active' => false]);
        $member = $member->fresh();

        $this->actingAsMfa($member)->get('/admin/dre')->assertForbidden();
    }

    public function test_the_profile_is_what_opens_the_dre_not_a_stored_grant(): void
    {
        // Vínculo na Equipe sem o perfil (a tela não cria): nem com linha gravada entra, e o menu não recebe o módulo.
        $user = $this->adminWith([['financeiro_dre', 'view']]);
        $user->workspaces()->update(['role' => UserRole::CompanyUser->value]);
        $user = $user->fresh();

        $this->actingAsMfa($user)->get('/admin/dre')->assertForbidden();
        $this->assertSame([], $user->adminPermissionMatrixForFrontend());
    }

    public function test_the_profile_rule_applies_only_to_talents(): void
    {
        $this->inPasseg(function () {
            $member = $this->adminWith([]);

            $this->assertFalse(AdminPermissionModule::FinanceiroDre->includedInTeamProfile());
            $this->assertFalse($member->canAccessAdmin(AdminPermissionModule::FinanceiroDre, PermissionAction::View));
            $this->assertArrayNotHasKey('financeiro_dre', $member->adminPermissionMatrixForFrontend());
        });
    }

    public function test_team_screen_shows_dre_as_included_in_the_profile(): void
    {
        $this->assertContains(AdminPermissionModule::FinanceiroDre, AdminPermissionModule::all());
        $this->assertSame('Financeiro · DRE', AdminPermissionModule::FinanceiroDre->label());

        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $member = $this->adminWith([]);

        $this->actingAsMfa($owner)->get("/admin/users/{$member->id}/edit")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where(
                'permissionModules',
                fn ($modules): bool => collect($modules)->where('included', true)->pluck('value')->all() === ['financeiro_dre'],
            ));
    }

    public function test_passeg_has_no_dre_routes_and_does_not_see_talents_data(): void
    {
        $account = $this->account();
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2026, 'month' => 1, 'amount_cents' => 123]);

        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        foreach (['/passeg/admin/dre', '/passeg/admin/financeiro/dre', '/passeg/admin/financeiro/dre/lancamentos'] as $uri) {
            $this->actingAsMfa($passegOwner)->get($uri)->assertNotFound();
        }
        $this->actingAsMfa($passegOwner)->put('/passeg/admin/dre/lancamentos', $this->entriesPayload($account))->assertNotFound();
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/dre/plano-padrao')->assertNotFound();
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/dre/meses/2026/1/fechar')->assertNotFound();

        $this->inPasseg(function () {
            $this->assertSame(0, DreAccount::query()->count());
            $this->assertSame(0, DreEntry::query()->count());
        });
        $this->assertSame(1, DreEntry::query()->count());
    }
}
