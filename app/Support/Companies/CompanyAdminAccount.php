<?php

declare(strict_types=1);

namespace App\Support\Companies;

use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\User;
use App\Support\EmailAddress;

/**
 * Conta que já usa o e-mail informado como administrador de uma empresa nova, no inquilino corrente. O mesmo e-mail
 * administra várias empresas: a conta de portal é reaproveitada; a da equipe interna não vira conta de empresa.
 */
final class CompanyAdminAccount
{
    public const RESERVED_MESSAGE = 'Este e-mail pertence a um usuário da equipe interna ou de outro ambiente e não pode ser administrador de empresa.';

    public static function find(string $email): ?User
    {
        return EmailAddress::users($email)->orderBy('id')->first();
    }

    /** O e-mail é de alguém que não é só usuário de portal de empresa (equipe interna ou revisor antigo). */
    public static function isReserved(string $email): bool
    {
        return EmailAddress::users($email)
            ->where(fn ($q) => $q
                ->whereNotIn('role', [UserRole::CompanyAdmin->value, UserRole::CompanyUser->value])
                ->orWhere('is_owner', true)
                ->orWhereHas('workspaces', fn ($w) => $w->where('workspace_type', '!=', WorkspaceType::Company)))
            ->exists();
    }
}
