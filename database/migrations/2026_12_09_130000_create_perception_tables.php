<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Boas-vindas com vídeo + questionário de percepção (PRD 7.14). Separado do NR-1 (surveys/survey_results).
 *
 * - perception_onboarding_responses: questionário do empresário (admin do /admin com company_id nulo, ou
 *   company_admin com a empresa dele). Uma por usuário no inquilino.
 * - perception_employee_links: link público dos colaboradores, um por empresa. Busca pelo hash do token; o token
 *   em si fica criptografado (com a chave do inquilino) só para o admin e o company_admin copiarem o link.
 * - perception_employee_responses: respostas anônimas dos colaboradores. Sem coluna que identifique a pessoa e sem
 *   data além do mês (sem created_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perception_onboarding_responses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('audience', 20)->default('owner');
            $table->json('answers');
            $table->boolean('video_completed')->default(false);
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['tenant_key', 'user_id'], 'perception_onboarding_tenant_user_unique');
        });

        Schema::create('perception_employee_links', function (Blueprint $table) {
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

            $table->unique(['tenant_key', 'company_id'], 'perception_links_tenant_company_unique');
            $table->unique(['tenant_key', 'token_hash'], 'perception_links_tenant_token_unique');
        });

        Schema::create('perception_employee_responses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->json('answers');
            $table->char('completed_month', 7);

            $table->index(['tenant_key', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perception_employee_responses');
        Schema::dropIfExists('perception_employee_links');
        Schema::dropIfExists('perception_onboarding_responses');
    }
};
