<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marcação visual «Cliente PASSEG» (organização interna da equipe Talents). Só muda a cor e o selo da empresa nas telas
 * do admin da Talents: não altera acesso, isolamento entre inquilinos, logins, e-mails nem campanhas. Sem migração de
 * dados: toda empresa nasce desmarcada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('is_passeg_client')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('is_passeg_client');
        });
    }
};
