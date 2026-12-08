<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consistência do banco único: em toda tabela de dados, o `tenant_key` do registro é igual ao do pai a que ele
 * aponta (cada chave estrangeira para outra tabela de dados, e `company_id` mesmo sem chave declarada). Um filho
 * com inquilino diferente do pai seria dado de um lado pendurado no outro. Consulta sem filtro de propósito: olha
 * os dois inquilinos de uma vez (usado pelo `tenants:check-consistency` e pelos testes).
 */
final class TenantConsistency
{
    /**
     * @return list<array{table: string, column: string, parent: string, rows: int}>
     */
    public static function mismatches(): array
    {
        $found = [];
        foreach (self::relations() as [$table, $column, $parent, $parentColumn]) {
            $rows = (int) DB::table($table.' as c')
                ->join($parent.' as p', 'p.'.$parentColumn, '=', 'c.'.$column)
                ->whereColumn('c.tenant_key', '<>', 'p.tenant_key')
                ->count();
            if ($rows > 0) {
                $found[] = ['table' => $table, 'column' => $column, 'parent' => $parent, 'rows' => $rows];
            }
        }

        return $found;
    }

    /**
     * Pares filho → pai entre tabelas de dados (ambas com `tenant_key`).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function relations(): array
    {
        $relations = [];
        foreach (TenantTables::ALL as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_key')) {
                continue;
            }
            $seen = [];
            foreach (Schema::getForeignKeys($table) as $foreign) {
                if (count($foreign['columns']) !== 1 || ! TenantTables::has($foreign['foreign_table'])) {
                    continue;
                }
                $column = $foreign['columns'][0];
                $relations[] = [$table, $column, $foreign['foreign_table'], $foreign['foreign_columns'][0] ?? 'id'];
                $seen[$column] = true;
            }
            if (! isset($seen['company_id']) && $table !== 'companies' && Schema::hasColumn($table, 'company_id')) {
                $relations[] = [$table, 'company_id', 'companies', 'id'];
            }
        }

        return $relations;
    }
}
