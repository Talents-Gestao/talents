<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tokens de senha (redefinição e convite) por inquilino: no banco único o mesmo e-mail pode existir nos dois
 * inquilinos, então a chave passa a ser (tenant_key, email). A tabela é recriada com os tokens existentes (todos da
 * Talents), porque convites não expiram e não podem se perder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_tokens_tenant', function (Blueprint $table) {
            $table->string('tenant_key', 20)->default('talents');
            $table->string('email');
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->primary(['tenant_key', 'email']);
        });

        DB::table('password_reset_tokens_tenant')->insertUsing(
            ['email', 'token', 'created_at'],
            DB::table('password_reset_tokens')->select(['email', 'token', 'created_at']),
        );

        Schema::drop('password_reset_tokens');
        Schema::rename('password_reset_tokens_tenant', 'password_reset_tokens');
    }

    public function down(): void
    {
        Schema::create('password_reset_tokens_single', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        DB::table('password_reset_tokens_single')->insertUsing(
            ['email', 'token', 'created_at'],
            DB::table('password_reset_tokens')->where('tenant_key', 'talents')->select(['email', 'token', 'created_at']),
        );

        Schema::drop('password_reset_tokens');
        Schema::rename('password_reset_tokens_single', 'password_reset_tokens');
    }
};
