<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\WorkspaceType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Equipe Talents: perfil «Admin Talents» (Owner, acesso total) ou «Usuário» (acesso pela matriz). Só o Owner acessa a
 * Equipe; ninguém remove nem desativa a si mesmo; o último Owner ativo nunca é removido, desativado nem rebaixado.
 */
class EquipeOwnerProfilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function grant(string $module, string $action = 'view'): array
    {
        return ['module' => $module, 'action' => $action];
    }

    private function fresh(User $user): User
    {
        $user = $user->fresh();
        $user->setActiveWorkspace($user->talentsWorkspace()?->fresh(['adminPermissions']));

        return $user;
    }

    public function test_creating_a_usuario_yields_a_non_owner_with_only_the_checked_grants(): void
    {
        $owner = User::factory()->talentsOwner()->create();

        $this->actingAs($owner)->post(route('admin.users.store'), [
            'name' => 'Nova Usuária',
            'email' => 'nova@talents.local',
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [$this->grant('companies')],
        ])->assertRedirect(route('admin.users.index'));

        $created = $this->fresh(User::query()->where('email', 'nova@talents.local')->sole());
        $this->assertFalse($created->isTalentsAdmin());
        $this->assertFalse((bool) $created->is_owner);
        $this->assertFalse((bool) $created->talentsWorkspace()->is_owner);
        $this->assertSame(
            [['companies', 'view']],
            $created->talentsWorkspace()->adminPermissions()->get()->map(fn ($p) => [$p->module->value, $p->action->value])->all(),
        );
        $this->assertTrue($created->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View));
        $this->assertFalse($created->canAccessAdmin(AdminPermissionModule::FinanceiroVendas, PermissionAction::View));
    }

    public function test_the_profile_is_required_and_the_form_never_defaults_to_admin(): void
    {
        $owner = User::factory()->talentsOwner()->create();

        $this->actingAs($owner)->get(route('admin.users.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Users/Form')
                ->where('profiles.0.value', 'usuario')
                ->where('user', null));

        $this->actingAs($owner)->post(route('admin.users.store'), [
            'name' => 'Sem Perfil',
            'email' => 'semperfil@talents.local',
            'is_active' => true,
            'is_commercial' => false,
        ])->assertSessionHasErrors('profile');
        $this->assertDatabaseMissing('users', ['email' => 'semperfil@talents.local']);
    }

    public function test_the_suggested_grants_are_only_stored_when_submitted(): void
    {
        $owner = User::factory()->talentsOwner()->create();

        $this->actingAs($owner)->post(route('admin.users.store'), [
            'name' => 'Sem Marcação',
            'email' => 'semmarcacao@talents.local',
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [],
        ])->assertRedirect(route('admin.users.index'));

        $created = User::query()->where('email', 'semmarcacao@talents.local')->sole();
        $this->assertSame(0, $created->talentsWorkspace()->adminPermissions()->count());
    }

    public function test_creating_an_admin_talents_stores_the_owner_without_matrix_rows(): void
    {
        $owner = User::factory()->talentsOwner()->create();

        $this->actingAs($owner)->post(route('admin.users.store'), [
            'name' => 'Novo Owner',
            'email' => 'owner2@talents.local',
            'profile' => 'admin_talents',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [$this->grant('companies')],
        ])->assertRedirect(route('admin.users.index'));

        $created = $this->fresh(User::query()->where('email', 'owner2@talents.local')->sole());
        $this->assertTrue($created->isTalentsAdmin());
        $this->assertTrue((bool) $created->is_owner);
        $this->assertSame(0, $created->talentsWorkspace()->adminPermissions()->count());
    }

    /** Caso pós-deploy: Usuário criado sem grants (enquanto todo admin tinha acesso total) recebe o acesso pela tela. */
    public function test_editing_a_usuario_without_grants_and_granting_through_the_screen(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        $user = User::factory()->superAdmin()->create(['is_owner' => false]);

        $this->actingAs($user)->get(route('admin.financeiro.vendas.index'))->assertForbidden();

        $this->actingAs($owner)->get(route('admin.users.edit', $user))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('user.profile', 'usuario')->where('user.permissions', []));

        $this->actingAs($owner)->put(route('admin.users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [$this->grant('financeiro_vendas')],
        ])->assertRedirect(route('admin.users.index'));

        $this->actingAs($this->fresh($user))->get(route('admin.financeiro.vendas.index'))->assertOk();
        $this->actingAs($this->fresh($user))->get(route('admin.financeiro.comissoes.index'))->assertForbidden();
        $this->assertFalse($this->fresh($user)->isTalentsAdmin());
    }

    public function test_a_non_owner_gets_403_on_equipe_even_with_a_grant_attempt(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        $user = User::factory()->superAdmin()->create(['is_owner' => false]);

        // A Equipe não é concedível: o pedido é recusado e nada é gravado.
        $this->actingAs($owner)->put(route('admin.users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [$this->grant('equipe')],
        ])->assertSessionHasErrors();
        $this->assertSame(0, $user->talentsWorkspace()->adminPermissions()->count());

        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.users.edit', $owner))->assertForbidden();
        $this->actingAs($user)->delete(route('admin.users.destroy', $owner))->assertForbidden();
        $this->actingAs($user)->post(route('admin.users.mfa.reset', $owner))->assertForbidden();
        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_nobody_removes_or_deactivates_themselves(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        User::factory()->talentsOwner()->create();

        $this->actingAs($owner)->delete(route('admin.users.destroy', $owner))->assertSessionHas('error');
        $this->actingAs($owner)->put(route('admin.users.update', $owner), [
            'name' => $owner->name,
            'email' => $owner->email,
            'profile' => 'admin_talents',
            'is_active' => false,
            'is_commercial' => false,
        ])->assertSessionHasErrors('is_active');

        $this->assertTrue((bool) $owner->fresh()->is_active);
        $this->assertTrue($owner->workspaces()->where('workspace_type', WorkspaceType::Talents)->exists());
    }

    public function test_the_last_active_owner_cannot_be_demoted_removed_or_deactivated(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        $inactiveOwner = User::factory()->talentsOwner()->create(['is_active' => false]);

        // Único Owner ativo: não se rebaixa a Usuário.
        $this->actingAs($owner)->put(route('admin.users.update', $owner), [
            'name' => $owner->name,
            'email' => $owner->email,
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [],
        ])->assertSessionHasErrors('profile');
        $this->assertTrue($this->fresh($owner)->isTalentsAdmin());

        // Com um segundo Owner ativo, o primeiro pode remover e desativar o outro, mas não o deixa sem Owner ativo.
        $second = User::factory()->talentsOwner()->create();
        $this->actingAs($owner)->put(route('admin.users.update', $second), [
            'name' => $second->name,
            'email' => $second->email,
            'profile' => 'admin_talents',
            'is_active' => false,
            'is_commercial' => false,
        ])->assertRedirect(route('admin.users.index'));
        $this->assertFalse((bool) $second->fresh()->is_active);

        // Agora o único ativo é ele mesmo (o inativo não conta): não pode se rebaixar.
        $this->actingAs($owner)->put(route('admin.users.update', $owner), [
            'name' => $owner->name,
            'email' => $owner->email,
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [],
        ])->assertSessionHasErrors('profile');

        $this->actingAs($owner)->delete(route('admin.users.destroy', $inactiveOwner))->assertRedirect(route('admin.users.index'));
        $this->assertTrue($this->fresh($owner)->isTalentsAdmin());
    }

    /**
     * Invariante: nenhuma ação da Equipe deixa o sistema sem Admin Talents (Owner) ativo, nem tentando sozinho nem com
     * dois Owners rebaixando, desativando ou removendo um ao outro em sequência.
     */
    public function test_no_sequence_of_equipe_actions_leaves_the_system_without_an_active_owner(): void
    {
        $first = User::factory()->talentsOwner()->create();
        $second = User::factory()->talentsOwner()->create();
        $payload = fn (User $u, string $profile, bool $active) => [
            'name' => $u->name,
            'email' => $u->email,
            'profile' => $profile,
            'is_active' => $active,
            'is_commercial' => false,
            'permissions' => [],
        ];

        // Dois Owners ativos: o primeiro rebaixa o segundo (permitido); sobra 1.
        $this->actingAs($first)->put(route('admin.users.update', $second), $payload($second, 'usuario', true))
            ->assertRedirect(route('admin.users.index'));
        $this->assertSame(1, $this->activeOwners());

        // O rebaixado não volta à Equipe para rebaixar, desativar ou remover o Owner restante.
        $demoted = $this->fresh($second);
        $this->actingAs($demoted)->put(route('admin.users.update', $first), $payload($first, 'usuario', true))->assertForbidden();
        $this->actingAs($demoted)->put(route('admin.users.update', $first), $payload($first, 'admin_talents', false))->assertForbidden();
        $this->actingAs($demoted)->delete(route('admin.users.destroy', $first))->assertForbidden();
        $this->assertSame(1, $this->activeOwners());

        // O único Owner ativo tenta sair de todas as formas: rebaixar, desativar, os dois juntos, remover.
        foreach ([['usuario', true], ['admin_talents', false], ['usuario', false]] as [$profile, $active]) {
            $this->actingAs($first)->put(route('admin.users.update', $first), $payload($first, $profile, $active))
                ->assertSessionHasErrors();
            $this->assertSame(1, $this->activeOwners());
        }
        $this->actingAs($first)->delete(route('admin.users.destroy', $first))->assertSessionHas('error');
        $this->assertSame(1, $this->activeOwners());
        $this->assertTrue($this->fresh($first)->isTalentsAdmin());

        // Promovido de volta, os dois se desativam em sequência: o segundo passo é recusado.
        $this->actingAs($first)->put(route('admin.users.update', $second), $payload($second, 'admin_talents', true))
            ->assertRedirect(route('admin.users.index'));
        $this->assertSame(2, $this->activeOwners());
        $this->actingAs($first)->put(route('admin.users.update', $second), $payload($second, 'admin_talents', false))
            ->assertRedirect(route('admin.users.index'));
        $this->assertSame(1, $this->activeOwners());
        $this->actingAs($first)->put(route('admin.users.update', $first), $payload($first, 'admin_talents', false))
            ->assertSessionHasErrors();
        $this->assertSame(1, $this->activeOwners());
    }

    private function activeOwners(): int
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('workspaces', fn ($q) => $q
                ->where('workspace_type', WorkspaceType::Talents)
                ->where('is_owner', true)
                ->where('is_active', true))
            ->count();
    }

    public function test_the_owner_sees_everything_including_opportunities_and_the_list_shows_both_profiles(): void
    {
        $owner = User::factory()->talentsOwner()->create(['name' => 'Ana Owner']);
        User::factory()->superAdmin()->create(['is_owner' => false, 'name' => 'Bruno Usuário']);

        foreach ([
            route('admin.dashboard'),
            route('admin.financeiro.comissoes.index'),
            route('admin.users.index'),
            route('admin.companies.index'),
            route('admin.nr1-opportunities.index'),
            '/nr1/oportunidades',
        ] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }

        $this->actingAs($owner)->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('users', fn ($users) => collect($users)->pluck('profile_label', 'name')->all() === [
                    'Ana Owner' => 'Admin Talents',
                    'Bruno Usuário' => 'Usuário',
                ]));
        $this->assertSame(['*' => true], $this->fresh($owner)->adminPermissionMatrixForFrontend());
    }
}
