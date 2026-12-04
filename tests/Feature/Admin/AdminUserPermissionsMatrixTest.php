<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tela da Equipe (Configuração → Equipe): só o Admin Talents abre; toda conta dela tem acesso total, então a tela
 * mostra «Acesso total» no lugar da matriz e não mexe nas permissões já gravadas.
 */
class AdminUserPermissionsMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_an_admin_talents_without_matrix_keeps_recorded_rows_and_full_access(): void
    {
        $this->withoutVite();

        $admin = User::factory()->superAdmin()->create();
        $collaborator = User::factory()->superAdmin()->create([
            'name' => 'Colaborador Teste',
            'email' => 'colab-perms@example.com',
        ]);

        $workspace = $collaborator->talentsWorkspace();
        app(SyncAdminUserPermissions::class)->execute($workspace, [
            ['module' => AdminPermissionModule::Dashboard->value, 'action' => PermissionAction::View->value],
        ]);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $collaborator), [
                'name' => 'Colaborador Renomeado',
                'email' => $collaborator->email,
                'is_active' => true,
                'is_commercial' => false,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame('Colaborador Renomeado', $collaborator->fresh()->name);
        $this->assertSame(1, $workspace->adminPermissions()->count());

        $this->actingAs($collaborator->fresh())
            ->get(route('admin.financeiro.vendas.index'))
            ->assertOk();
    }

    public function test_edit_form_shows_full_access_instead_of_the_matrix(): void
    {
        $this->withoutVite();

        $admin = User::factory()->superAdmin()->create();
        $collaborator = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $collaborator))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Form')
                ->where('fullAccess', true)
                ->missing('user.is_owner')
                ->has('permissionModules')
                ->has('permissionActions')
                ->where(
                    'permissionModules',
                    fn ($modules) => collect($modules)->pluck('value')->doesntContain('training')
                        && collect($modules)->pluck('label')->doesntContain('Capacitação'),
                )
            );
    }

    /** A tela de permissões (Equipe) é só do Admin Talents: os perfis da empresa recebem 403. */
    public function test_team_permission_screen_is_forbidden_to_company_profiles(): void
    {
        $company = Company::query()->create(['name' => 'Empresa X', 'cnpj' => '11.111.111/0001-11', 'is_active' => true]);
        $target = User::factory()->superAdmin()->create();

        foreach ([User::factory()->companyAdmin($company->id)->create(), User::factory()->companyUser($company->id)->create()] as $user) {
            $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.users.edit', $target))->assertForbidden();
            $this->actingAs($user)->put(route('admin.users.update', $target), ['name' => 'X', 'email' => $target->email])->assertForbidden();
            $this->actingAs($user)->post(route('admin.users.mfa.reset', $target))->assertForbidden();
        }
    }
}
