<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Enums\AdminPermissionModule;
use App\Enums\DreGroup;
use App\Enums\PermissionAction;
use App\Models\AdminUserPermission;
use App\Models\Company;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Acesso ao DRE: só a Equipe Talents com «Financeiro · DRE» (o Owner sempre); Ver, Editar e Validar separados;
 * empresa cliente 403; sem sessão vai ao login; na PASSEG as rotas não existem (404) e os dados não se misturam.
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
        $this->get('/admin/financeiro/dre/lancamentos')->assertRedirect();
        $this->assertStringContainsString('login', (string) $this->get('/admin/financeiro/dre/contas')->headers->get('Location'));
        $this->put('/admin/financeiro/dre/lancamentos', [])->assertRedirect();
    }

    public function test_company_users_are_refused(): void
    {
        $company = Company::query()->create(['name' => 'Cliente', 'is_active' => true]);
        $admin = User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id]);
        $user = User::factory()->companyUser($company->id)->mfaVerified()->create(['company_id' => $company->id]);
        $account = $this->account();

        foreach ([$admin, $user] as $who) {
            $this->actingAsMfa($who)->get('/admin/financeiro/dre')->assertForbidden();
            $this->actingAsMfa($who)->get('/admin/financeiro/dre/lancamentos')->assertForbidden();
            $this->actingAsMfa($who)->put('/admin/financeiro/dre/lancamentos', $this->entriesPayload($account))->assertForbidden();
        }
        $this->assertSame(0, DreEntry::query()->count());
    }

    public function test_team_member_without_the_dre_grant_is_refused_even_with_the_legacy_finance_grant(): void
    {
        $user = $this->adminWith([['financeiro', 'view'], ['financeiro', 'edit'], ['financeiro_resumo', 'view']]);
        $account = $this->account();

        $this->actingAsMfa($user)->get('/admin/financeiro/dre')->assertForbidden();
        $this->actingAsMfa($user)->get('/admin/financeiro/dre/lancamentos')->assertForbidden();
        $this->actingAsMfa($user)->get('/admin/financeiro/dre/contas')->assertForbidden();
        $this->actingAsMfa($user)->put('/admin/financeiro/dre/lancamentos', $this->entriesPayload($account))->assertForbidden();
        $this->actingAsMfa($user)->post('/admin/financeiro/dre/meses/2026/1/fechar')->assertForbidden();
    }

    public function test_view_edit_and_validate_are_separate(): void
    {
        $account = $this->account();

        $viewer = $this->adminWith([['financeiro_dre', 'view']]);
        $this->actingAsMfa($viewer)->get('/admin/financeiro/dre')->assertOk();
        $this->actingAsMfa($viewer)->get('/admin/financeiro/dre/lancamentos')->assertOk();
        $this->actingAsMfa($viewer)->get('/admin/financeiro/dre/contas')->assertOk();
        $this->actingAsMfa($viewer)->put('/admin/financeiro/dre/lancamentos', $this->entriesPayload($account))->assertForbidden();
        $this->actingAsMfa($viewer)->post('/admin/financeiro/dre/plano-padrao')->assertForbidden();
        $this->actingAsMfa($viewer)->delete("/admin/financeiro/dre/contas/{$account->id}")->assertForbidden();
        $this->actingAsMfa($viewer)->post('/admin/financeiro/dre/meses/2026/1/fechar')->assertForbidden();

        $editor = $this->adminWith([['financeiro_dre', 'view'], ['financeiro_dre', 'edit']]);
        $this->actingAsMfa($editor)->from('/admin/financeiro/dre/lancamentos')
            ->put('/admin/financeiro/dre/lancamentos', $this->entriesPayload($account))->assertSessionHas('success');
        $this->actingAsMfa($editor)->post('/admin/financeiro/dre/meses/2026/1/fechar')->assertForbidden();
        $this->actingAsMfa($editor)->post('/admin/financeiro/dre/meses/2026/1/reabrir', ['reason' => 'Motivo com mais de 10'])->assertForbidden();

        $closer = $this->adminWith([['financeiro_dre', 'validate']]);
        $this->actingAsMfa($closer)->post('/admin/financeiro/dre/meses/2026/1/fechar')->assertSessionHas('success');
        $this->actingAsMfa($closer)->put('/admin/financeiro/dre/lancamentos', $this->entriesPayload($account))->assertForbidden();

        $this->assertSame(1_000, DreEntry::query()->value('amount_cents'));
    }

    public function test_dre_is_listed_in_team_permissions_with_view_edit_and_validate(): void
    {
        $this->assertContains(AdminPermissionModule::FinanceiroDre, AdminPermissionModule::all());
        $this->assertSame('Financeiro · DRE', AdminPermissionModule::FinanceiroDre->label());
        $this->assertTrue(AdminPermissionModule::FinanceiroDre->allowsAction(PermissionAction::Validate));
        $this->assertNotContains(AdminPermissionModule::FinanceiroDre, AdminPermissionModule::legacyExpansionMap()['financeiro']);

        $viewer = $this->adminWith([['financeiro_dre', 'view']]);
        $this->assertSame(['view'], $viewer->adminPermissionMatrixForFrontend()['financeiro_dre']);
    }

    public function test_passeg_has_no_dre_routes_and_does_not_see_talents_data(): void
    {
        $account = $this->account();
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2026, 'month' => 1, 'amount_cents' => 123]);

        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        foreach (['/passeg/admin/financeiro/dre', '/passeg/admin/financeiro/dre/lancamentos', '/passeg/admin/financeiro/dre/contas'] as $uri) {
            $this->actingAsMfa($passegOwner)->get($uri)->assertNotFound();
        }
        $this->actingAsMfa($passegOwner)->put('/passeg/admin/financeiro/dre/lancamentos', $this->entriesPayload($account))->assertNotFound();
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/financeiro/dre/plano-padrao')->assertNotFound();
        $this->actingAsMfa($passegOwner)->post('/passeg/admin/financeiro/dre/meses/2026/1/fechar')->assertNotFound();

        $this->inPasseg(function () {
            $this->assertSame(0, DreAccount::query()->count());
            $this->assertSame(0, DreEntry::query()->count());
        });
        $this->assertSame(1, DreEntry::query()->count());
    }
}
