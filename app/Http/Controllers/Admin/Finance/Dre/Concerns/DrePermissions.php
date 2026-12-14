<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre\Concerns;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use Illuminate\Http\Request;

/** O que o usuário pode fazer no DRE (a rota já recusa; isto só decide o que a tela mostra). */
trait DrePermissions
{
    /** @return array{edit: bool, validate: bool} */
    protected function drePermissions(Request $request): array
    {
        $user = $request->user();

        return [
            'edit' => (bool) $user?->canAccessAdmin(AdminPermissionModule::FinanceiroDre, PermissionAction::Edit),
            'validate' => (bool) $user?->canAccessAdmin(AdminPermissionModule::FinanceiroDre, PermissionAction::Validate),
        ];
    }

    protected function dreYear(Request $request): int
    {
        $year = (int) $request->query('ano', (string) now('America/Sao_Paulo')->year);

        return $year >= 2000 && $year <= 2100 ? $year : (int) now('America/Sao_Paulo')->year;
    }
}
