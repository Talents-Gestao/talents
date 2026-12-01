<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nova origem da fila comercial do NR-1: «Orçamento do plano de ação» (`action_plan_quote`), pedido pela empresa no Plano
 * de ação. Só amplia a regra CHECK do PostgreSQL (a suíte em SQLite não tem a restrição); nenhum dado muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE nr1_opportunities DROP CONSTRAINT IF EXISTS nr1_opportunities_origin_check');
        DB::statement("ALTER TABLE nr1_opportunities ADD CONSTRAINT nr1_opportunities_origin_check CHECK (origin IN ('training_request', 'solution_suggestion', 'solution_request', 'action_plan_quote'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Não apaga pedidos já feitos: a regra antiga volta só para linhas novas (NOT VALID).
        DB::statement('ALTER TABLE nr1_opportunities DROP CONSTRAINT IF EXISTS nr1_opportunities_origin_check');
        DB::statement("ALTER TABLE nr1_opportunities ADD CONSTRAINT nr1_opportunities_origin_check CHECK (origin IN ('training_request', 'solution_suggestion', 'solution_request')) NOT VALID");
    }
};
