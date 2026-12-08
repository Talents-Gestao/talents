<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acesso da empresa cliente vinculada a um inquilino (a PASSEG, cliente da Talents) vira login nesse inquilino
 * (PRD 2.7, App\Tenancy\TenantAccessProvisioner).
 *
 * - users.provisioned_from_user_id: no usuário do inquilino, o id do usuário da Talents cujo Acesso o criou. Sem
 *   chave estrangeira de propósito: é o único vínculo entre inquilinos, e o pai fica no outro lado (a conferência
 *   tenants:check-consistency só olha chaves estrangeiras e company_id).
 * - tenant_access_audit_logs: auditoria de cada provisionamento, alteração, desativação e reativação, gravada no lado
 *   de quem agiu (a Talents).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('provisioned_from_user_id')->nullable();
            $table->unique(['tenant_key', 'provisioned_from_user_id'], 'users_tenant_provisioned_from_unique');
        });

        Schema::create('tenant_access_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->string('target_tenant', 20);
            $table->string('action', 30);
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            // Sem chave estrangeira: a trilha fica mesmo depois que o Acesso (e a conta) é excluído na Talents.
            $table->unsignedBigInteger('source_user_id')->nullable()->index();
            $table->unsignedBigInteger('target_user_id')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_access_audit_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_tenant_provisioned_from_unique');
            $table->dropColumn('provisioned_from_user_id');
        });
    }
};
