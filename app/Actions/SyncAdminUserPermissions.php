<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\UserWorkspace;

class SyncAdminUserPermissions
{
    /**
     * Grava a matriz de permissões do /admin de um vínculo Talents (Usuário). Admin Talents (Owner): acesso total, não
     * grava linhas e apaga as que houver. Módulos só do Owner (Equipe) nunca são gravados.
     *
     * @param  array<int, array{module: string, action: string}>  $permissions
     */
    public function execute(UserWorkspace $workspace, array $permissions): void
    {
        if (! $workspace->isTalents()) {
            return;
        }

        if ($workspace->isOwner()) {
            $workspace->adminPermissions()->delete();

            return;
        }

        $allowedModules = array_map(
            static fn (AdminPermissionModule $m) => $m->value,
            AdminPermissionModule::grantable(),
        );
        $allowedActions = array_map(
            static fn (PermissionAction $a) => $a->value,
            AdminPermissionModule::matrixActions(),
        );

        $workspace->adminPermissions()->delete();

        $seen = [];
        foreach ($permissions as $row) {
            if (! isset($row['module'], $row['action'])) {
                continue;
            }

            $module = (string) $row['module'];
            $action = (string) $row['action'];
            $key = $module.'|'.$action;

            if (isset($seen[$key])) {
                continue;
            }

            if (! in_array($module, $allowedModules, true) || ! in_array($action, $allowedActions, true)) {
                continue;
            }

            // Ações restritas (ex.: «Validar») só nos módulos que as usam.
            if (! AdminPermissionModule::from($module)->allowsAction(PermissionAction::from($action))) {
                continue;
            }

            $seen[$key] = true;
            $workspace->adminPermissions()->create([
                'module' => $module,
                'action' => $action,
            ]);
        }
    }

    /**
     * Conjunto completo (todos os módulos × ações) — útil no backfill / defaults.
     *
     * @return list<array{module: string, action: string}>
     */
    public static function allGrants(): array
    {
        $rows = [];
        foreach (AdminPermissionModule::grantable() as $module) {
            foreach (AdminPermissionModule::matrixActions() as $action) {
                if (! $module->allowsAction($action)) {
                    continue;
                }
                $rows[] = [
                    'module' => $module->value,
                    'action' => $action->value,
                ];
            }
        }

        return $rows;
    }

    /**
     * Default para novo colaborador: só Painel (não Financeiro/Comercial até alguém marcar).
     *
     * @return list<array{module: string, action: string}>
     */
    public static function defaultNewCollaboratorGrants(): array
    {
        $rows = [];
        foreach (PermissionAction::all() as $action) {
            $rows[] = [
                'module' => AdminPermissionModule::Dashboard->value,
                'action' => $action->value,
            ];
        }

        return $rows;
    }
}
