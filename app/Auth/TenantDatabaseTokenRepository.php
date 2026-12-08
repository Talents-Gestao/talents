<?php

namespace App\Auth;

use App\Tenancy\TenantManager;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;

/**
 * Tokens de senha (redefinição e convite) por inquilino: no banco único, o mesmo e-mail pode existir nos dois
 * inquilinos, então o token é gravado e procurado com o `tenant_key` corrente.
 */
class TenantDatabaseTokenRepository extends DatabaseTokenRepository
{
    protected function getTable()
    {
        return parent::getTable()->where('tenant_key', TenantManager::currentKey());
    }

    protected function getPayload($email, #[\SensitiveParameter] $token)
    {
        return parent::getPayload($email, $token) + ['tenant_key' => TenantManager::currentKey()];
    }
}
