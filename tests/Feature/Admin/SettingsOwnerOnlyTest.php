<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Configuração · Geral (chaves de IA e do Whisper, SMTP, Sólides, aprovação e limites de IA de Feedbacks) é só do
 * Admin Talents (Owner), como a Equipe: não é concedível e grant gravado antes não vale mais.
 */
class SettingsOwnerOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    /**
     * Usuário Talents com o grant antigo de Configuração · Geral gravado direto no banco (como em produção).
     *
     * @param  list<PermissionAction>  $actions
     */
    private function memberWithLegacySettingsGrant(array $actions): User
    {
        $user = User::factory()->superAdmin()->create();
        foreach ($actions as $action) {
            $user->talentsWorkspace()->adminPermissions()->create([
                'module' => AdminPermissionModule::Settings->value,
                'action' => $action->value,
            ]);
        }

        return $user->fresh();
    }

    public function test_settings_is_owner_only_and_not_grantable(): void
    {
        $this->assertTrue(AdminPermissionModule::Settings->isOwnerOnly());
        $this->assertNotContains(AdminPermissionModule::Settings, AdminPermissionModule::grantable());
        $this->assertNotContains(
            AdminPermissionModule::Settings->value,
            array_column(SyncAdminUserPermissions::allGrants(), 'module'),
        );
    }

    public function test_a_non_owner_with_only_view_neither_opens_the_screen_nor_replaces_keys(): void
    {
        $viewer = $this->memberWithLegacySettingsGrant([PermissionAction::View]);

        $this->assertFalse($viewer->canAccessAdmin(AdminPermissionModule::Settings, PermissionAction::View));
        $this->assertArrayNotHasKey(AdminPermissionModule::Settings->value, $viewer->adminPermissionMatrixForFrontend());

        $this->actingAs($viewer)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.ai-settings.edit'))->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.settings.ai.update'), ['provider' => 'openai', 'api_key' => 'sk-trocada'])->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.ai-settings.update'), ['provider' => 'openai', 'api_key' => 'sk-trocada'])->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.settings.mail.update'), ['host' => 'smtp.exemplo.com'])->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.settings.solides.update'), ['token' => 'trocado'])->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.settings.feedback-ai.approve'))->assertForbidden();
    }

    public function test_a_non_owner_with_every_old_settings_action_still_gets_403(): void
    {
        $full = $this->memberWithLegacySettingsGrant(PermissionAction::all());

        $this->actingAs($full)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($full)->put(route('admin.settings.ai.update'), ['provider' => 'openai', 'api_key' => 'sk-trocada'])->assertForbidden();
        $this->actingAs($full)->post(route('admin.settings.mail.test'))->assertForbidden();
    }

    public function test_the_owner_opens_settings_and_the_equipe_never_offers_or_stores_it(): void
    {
        $owner = User::factory()->talentsOwner()->create();
        $this->actingAs($owner)->get(route('admin.settings.edit'))->assertOk();

        $this->actingAs($owner)->get(route('admin.users.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where(
                'permissionModules',
                fn ($modules) => ! collect($modules)->pluck('value')->contains(AdminPermissionModule::Settings->value),
            ));

        $this->actingAs($owner)->post(route('admin.users.store'), [
            'name' => 'Tentativa Configurações',
            'email' => 'config@talents.local',
            'profile' => 'usuario',
            'is_active' => true,
            'is_commercial' => false,
            'permissions' => [
                ['module' => AdminPermissionModule::Settings->value, 'action' => PermissionAction::View->value],
                ['module' => AdminPermissionModule::Settings->value, 'action' => PermissionAction::Edit->value],
            ],
        ])->assertSessionHasErrors(['permissions.0.module', 'permissions.1.module']);
        $this->assertFalse(User::query()->where('email', 'config@talents.local')->exists());

        // Quem já tinha o grant e é salvo na Equipe perde a linha (a sincronização só grava módulos concedíveis).
        $legacy = $this->memberWithLegacySettingsGrant([PermissionAction::View]);
        app(SyncAdminUserPermissions::class)->execute($legacy->talentsWorkspace(), [
            ['module' => AdminPermissionModule::Companies->value, 'action' => PermissionAction::View->value],
        ]);
        $this->assertSame(0, $legacy->talentsWorkspace()->adminPermissions()->where('module', AdminPermissionModule::Settings->value)->count());
    }
}
