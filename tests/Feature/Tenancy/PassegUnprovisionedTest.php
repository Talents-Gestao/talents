<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Inquilino PASSEG ainda não provisionado (banco não existe): sem o trait UsesPassegTenant, a conexão
 * tenant_passeg aponta para um banco SQLite inexistente, como o talents_passeg antes do tenants:create-database.
 */
class PassegUnprovisionedTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_passeg_path_answers_a_clean_404(): void
    {
        config(['app.debug' => false]);

        foreach (['/passeg', '/passeg/', '/passeg/login', '/passeg/admin/dashboard', '/passeg/pesquisa/abc', '/passeg/nao-existe'] as $uri) {
            $response = $this->get($uri);

            $response->assertNotFound();
            $this->assertStringNotContainsString('Stack trace', (string) $response->getContent(), $uri);
            $this->assertStringNotContainsString('QueryException', (string) $response->getContent(), $uri);
            $this->assertStringNotContainsString('An Error Occurred', (string) $response->getContent(), $uri);
        }

        $this->post('/passeg/login', ['email' => 'a@b.c', 'password' => 'x'])->assertNotFound();
    }

    public function test_unprovisioned_passeg_never_reads_talents_data(): void
    {
        Company::query()->create(['is_active' => true, 'name' => 'Cliente-Da-Talents', 'portal_slug' => 'cliente-talents', 'portal_enabled' => true]);

        // Enquanto a requisição está no contexto da PASSEG, nenhuma consulta pode ir para outra conexão.
        // (Nos testes o middleware volta ao padrão no fim da requisição; o que vem depois disso é da Talents.)
        $queriesOnTalents = 0;
        DB::listen(function ($query) use (&$queriesOnTalents) {
            if (app(TenantManager::class)->current()->key === 'passeg' && $query->connectionName !== 'tenant_passeg') {
                $queriesOnTalents++;
            }
        });

        $response = $this->get('/passeg/entrar/cliente-talents');

        $response->assertNotFound();
        $response->assertDontSee('Cliente-Da-Talents');
        $this->assertSame(0, $queriesOnTalents, 'A requisição em /passeg consultou o banco da Talents.');
    }

    public function test_talents_keeps_working_while_passeg_is_not_provisioned(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_status_without_laravel_view_uses_the_laravel_fallback_page(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->post('/__so-post', fn () => 'ok');

        $response = $this->get('/__so-post');

        $response->assertStatus(405);
        $response->assertSee('Não foi possível concluir a solicitação');
        $this->assertStringNotContainsString('An Error Occurred', (string) $response->getContent());
    }
}
