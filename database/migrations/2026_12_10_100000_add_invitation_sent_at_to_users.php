<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quando o último e-mail de convite (definir senha) saiu com sucesso para o usuário: coluna «Convite» da tela de
 * Acessos e limite de 1 reenvio por minuto. Nula = nunca enviado (ou só falhou).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('invitation_sent_at')->nullable()->after('password_set_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('invitation_sent_at');
        });
    }
};
