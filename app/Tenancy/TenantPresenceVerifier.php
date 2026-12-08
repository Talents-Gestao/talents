<?php

namespace App\Tenancy;

use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * Regras `exists:` e `unique:` (string ou Rule::exists/unique) filtradas pelo inquilino corrente em toda tabela de
 * dados ({@see TenantTables}): um id de outro inquilino não «existe», e o mesmo e-mail ou slug pode existir nos dois
 * lados. Vale para todas as regras, inclusive as novas, sem precisar lembrar de filtrar em cada uma.
 */
class TenantPresenceVerifier extends DatabasePresenceVerifier
{
    protected function table($table)
    {
        $query = parent::table($table);

        $bare = $this->bareTable($table);
        if (TenantTables::has($bare) && TenantManager::appliesTo($bare)) {
            $query->where('tenant_key', TenantManager::currentKey());
        }

        return $query;
    }

    /** Nome da tabela sem conexão ou esquema («conexao.tabela» → «tabela»). */
    private function bareTable(string $table): string
    {
        $position = strrpos($table, '.');

        return $position === false ? $table : substr($table, $position + 1);
    }
}
