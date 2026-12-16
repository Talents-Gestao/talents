<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoria das ações da equipe da Talents sobre dados da PASSEG (RecordTenantContext): quem (usuário da Talents, por
 * id, nome e e-mail em texto, sem FK para o outro inquilino), o quê (método, rota, caminho, status) e quando. A linha
 * fica no inquilino dos dados. Só aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_cross_actions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_key', 20)->default('talents')->index();
            $table->string('actor_tenant_key', 20);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('method', 10);
            $table->string('route_name')->nullable();
            $table->string('path', 500);
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_cross_actions');
    }
};
