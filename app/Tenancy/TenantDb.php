<?php

namespace App\Tenancy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta sem Eloquent (DB::table) já filtrada pelo inquilino corrente quando a tabela é de dados
 * ({@see TenantTables}); aceita alias («tabela as t»). Use no lugar de DB::table em todo código de aplicação:
 * DB::table direto escapa do filtro (ver teste de varredura). Tabelas-ponte e globais seguem sem filtro: o
 * inquilino vem dos ids das tabelas de dados que elas ligam.
 */
final class TenantDb
{
    public static function table(string $table): Builder
    {
        $query = DB::table($table);

        $parts = preg_split('/\s+as\s+/i', trim($table));
        $name = $parts[0];
        $alias = $parts[1] ?? $name;

        if (TenantTables::has($name) && TenantManager::appliesTo($name)) {
            $query->where($alias.'.tenant_key', TenantManager::currentKey());
        }

        return $query;
    }
}
