<?php

namespace App\Enums;

use App\Tenancy\TenantManager;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case CompanyAdmin = 'company_admin';
    case CompanyUser = 'company_user';
    // Revisor externo: fluxo removido em 04/12/2026. Fica para ler as contas que existem no banco (o login é recusado).
    case ExternalReviewer = 'external_reviewer';

    public function label(): string
    {
        return match ($this) {
            // Equipe interna do inquilino corrente: «Administrador Talents» na Talents, «Administrador PASSEG» no /passeg.
            self::SuperAdmin => 'Administrador '.app(TenantManager::class)->current()->name(),
            self::CompanyAdmin => 'Administrador da empresa',
            self::CompanyUser => 'Usuário da empresa',
            self::ExternalReviewer => 'Revisor externo',
        };
    }
}
