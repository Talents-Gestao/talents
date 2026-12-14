<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DRE gerencial da Talents (PRD 7.10.8): lançamento manual mensal por conta. Só tabelas novas (aditiva).
 *
 * - dre_service_lines: linhas de serviço (NR-1, Contratação, Direcionamento…) que classificam a receita.
 * - dre_accounts: contas editáveis dentro dos 7 grupos fixos (App\Enums\DreGroup); conta de receita aponta para
 *   uma linha (anulável: «Outras receitas»). Conta com lançamento só é desativada (FK restrict).
 * - dre_entries: valor do mês por conta, em centavos e sempre positivo (o grupo define se soma ou subtrai).
 *   company_id (escopo por empresa cliente) e service_line_id em custos ficam nulos nesta versão. Único por
 *   expressão com COALESCE: valores nulos não abrem brecha para duplicar (PostgreSQL e SQLite).
 * - dre_month_closings: mês fechado trava os lançamentos (closed_at preenchido); reabertura guarda quem e o motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dre_service_lines', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_key', 'name'], 'dre_service_lines_tenant_name_unique');
        });

        Schema::create('dre_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->string('group', 40);
            $table->string('name', 120);
            $table->foreignId('service_line_id')->nullable()->constrained('dre_service_lines')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_key', 'group', 'name'], 'dre_accounts_tenant_group_name_unique');
            $table->index(['tenant_key', 'group', 'sort_order'], 'dre_accounts_tenant_group_order_index');
        });

        Schema::create('dre_entries', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents');
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('dre_accounts')->restrictOnDelete();
            $table->foreignId('service_line_id')->nullable()->constrained('dre_service_lines')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedBigInteger('amount_cents')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_key', 'year', 'month'], 'dre_entries_tenant_period_index');
        });

        Schema::create('dre_month_closings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents');
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_key', 'year'], 'dre_month_closings_tenant_year_index');
        });

        DB::statement('CREATE UNIQUE INDEX dre_entries_scope_unique ON dre_entries '
            .'(tenant_key, COALESCE(company_id, 0), account_id, year, month, COALESCE(service_line_id, 0))');
        DB::statement('CREATE UNIQUE INDEX dre_month_closings_scope_unique ON dre_month_closings '
            .'(tenant_key, COALESCE(company_id, 0), year, month)');

        // O SQLite dos testes não aceita CHECK por ALTER; lá a validação do servidor é a barreira.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dre_entries ADD CONSTRAINT dre_entries_amount_non_negative CHECK (amount_cents >= 0)');
            DB::statement('ALTER TABLE dre_entries ADD CONSTRAINT dre_entries_month_range CHECK (month BETWEEN 1 AND 12)');
            DB::statement('ALTER TABLE dre_month_closings ADD CONSTRAINT dre_month_closings_month_range CHECK (month BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dre_month_closings');
        Schema::dropIfExists('dre_entries');
        Schema::dropIfExists('dre_accounts');
        Schema::dropIfExists('dre_service_lines');
    }
};
