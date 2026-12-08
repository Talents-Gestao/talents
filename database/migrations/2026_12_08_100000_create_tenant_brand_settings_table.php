<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca do inquilino editável pelo Owner (Configuração → Marca): uma linha por banco. Só é lida fora do
 * inquilino padrão (a Talents segue com a marca de config/tenants.php); campo nulo = valor de config/tenants.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_brand_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->nullable();
            $table->string('legal_name', 160)->nullable();
            $table->string('primary_color', 7)->nullable();
            $table->string('secondary_color', 7)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('website', 160)->nullable();
            $table->string('contact_email', 160)->nullable();
            // Remetente dos e-mails do inquilino: nome (vale com ou sem o SMTP do painel) e endereço de resposta.
            $table->string('mail_from_name', 80)->nullable();
            $table->string('reply_to_email', 160)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_brand_settings');
    }
};
