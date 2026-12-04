<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\WorkspaceType;
use App\Models\User;
use App\Support\AdminHomeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin Talents: todo super_admin ativo com vínculo Talents ativo tem acesso total ao /admin, sem grant e sem `is_owner`.
 */
class AdminTalentsMasterAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_without_grants_and_without_owner_flag_has_full_access(): void
    {
        $admin = User::factory()->superAdmin()->create(['is_owner' => false]);
        $this->assertSame(0, $admin->talentsWorkspace()->adminPermissions()->count());

        foreach (AdminPermissionModule::cases() as $module) {
            foreach (AdminPermissionModule::matrixActions() as $action) {
                $this->assertTrue($admin->canAccessAdmin($module, $action), $module->value.':'.$action->value);
            }
        }

        $this->assertTrue($admin->isTalentsAdmin());
        $this->assertSame(['*' => true], $admin->adminPermissionMatrixForFrontend());
        $this->assertSame(['*' => true], $admin->permissionMatrixForFrontend());
        $this->assertSame('admin.dashboard', app(AdminHomeResolver::class)->routeNameFor($admin));
    }

    public function test_limited_grants_recorded_before_do_not_restrict_and_stay_untouched(): void
    {
        $admin = User::factory()->superAdmin()->create(['is_owner' => false]);
        $workspace = $admin->talentsWorkspace();

        app(SyncAdminUserPermissions::class)->execute($workspace, [
            ['module' => AdminPermissionModule::FinanceiroVendas->value, 'action' => PermissionAction::View->value],
        ]);
        $admin->setActiveWorkspace($workspace->fresh());

        $this->assertTrue($admin->canAccessAdmin(AdminPermissionModule::FinanceiroContasAPagar, PermissionAction::Delete));
        $this->assertTrue($admin->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::Edit));
        $this->assertSame(1, $workspace->adminPermissions()->count());
    }

    public function test_owner_flag_changes_nothing(): void
    {
        $owner = User::factory()->superAdmin()->create(['is_owner' => true]);
        $admin = User::factory()->superAdmin()->create(['is_owner' => false]);

        $this->assertSame($owner->adminPermissionMatrixForFrontend(), $admin->adminPermissionMatrixForFrontend());
        $this->assertTrue($owner->canAccessAdmin(AdminPermissionModule::Equipe, PermissionAction::Delete));
        $this->assertTrue($admin->canAccessAdmin(AdminPermissionModule::Equipe, PermissionAction::Delete));
    }

    public function test_inactive_super_admin_has_no_admin_access(): void
    {
        $admin = User::factory()->superAdmin()->create([
            'is_owner' => true,
            'is_active' => false,
        ]);

        $this->assertFalse($admin->isTalentsAdmin());
        $this->assertFalse($admin->canAccessAdmin(AdminPermissionModule::Dashboard, PermissionAction::View));
        $this->assertSame([], $admin->adminPermissionMatrixForFrontend());
        $this->assertNull(app(AdminHomeResolver::class)->routeNameFor($admin));
    }

    public function test_super_admin_with_inactive_talents_workspace_has_no_admin_access(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $admin->talentsWorkspace()->update(['is_active' => false]);
        $admin->unsetRelation('workspaces');

        $this->assertFalse($admin->isTalentsAdmin());
        $this->assertFalse($admin->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View));
    }

    public function test_super_admin_without_talents_workspace_has_no_admin_access(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $admin->workspaces()->where('workspace_type', WorkspaceType::Talents)->delete();

        $this->assertFalse($admin->isTalentsAdmin());
        $this->assertFalse($admin->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View));
        $this->assertSame([], $admin->adminPermissionMatrixForFrontend());
    }
}
