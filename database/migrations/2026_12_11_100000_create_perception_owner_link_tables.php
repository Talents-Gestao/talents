<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jornada por link do empresário (PRD 7.14): vídeo → 7 perguntas → pesquisa NR-1. Só tabelas novas (aditiva).
 *
 * - perception_owner_links: link público do empresário, um por empresa. Busca pelo hash do token; o token fica
 *   criptografado só para o admin e o company_admin copiarem o link.
 * - perception_owner_responses: respostas das 7 perguntas pelo link, no nível da empresa (sem user_id e sem data além
 *   do mês). O único (tenant_key, company_id, completed_month) impõe, no servidor, uma conclusão por empresa e mês.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perception_owner_links', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->text('token_encrypted');
            $table->boolean('active')->default(true);
            $table->timestamp('released_at');
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('regenerated_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_key', 'company_id'], 'perception_owner_links_tenant_company_unique');
            $table->unique(['tenant_key', 'token_hash'], 'perception_owner_links_tenant_token_unique');
        });

        Schema::create('perception_owner_responses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->json('answers');
            $table->boolean('video_completed')->default(false);
            $table->char('completed_month', 7);

            $table->unique(['tenant_key', 'company_id', 'completed_month'], 'perception_owner_responses_company_month_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perception_owner_responses');
        Schema::dropIfExists('perception_owner_links');
    }
};
