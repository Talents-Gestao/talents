<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * /passeg liberado no banco único: responde sem nenhum provisionamento de banco (não existe mais banco do
 * inquilino), com login próprio, sem dado da Talents, e as páginas de erro continuam limpas.
 */
class PassegReleasedTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    public function test_passeg_answers_on_the_single_database_without_provisioning(): void
    {
        $this->get('/passeg/login')->assertOk();
        $this->get('/passeg')->assertRedirect(rtrim((string) config('app.url'), '/').'/passeg/dashboard');
        $this->get('/passeg/nao-existe')->assertNotFound();
    }

    public function test_passeg_never_shows_talents_portal_or_accepts_talents_login(): void
    {
        Company::query()->create(['is_active' => true, 'name' => 'Cliente-Da-Talents', 'portal_slug' => 'cliente-talents', 'portal_enabled' => true]);
        User::factory()->superAdmin()->create(['email' => 'so-talents@iso.test', 'password' => bcrypt('senha-talents')]);

        $this->get('/passeg/entrar/cliente-talents')->assertNotFound()->assertDontSee('Cliente-Da-Talents');

        $this->post('/passeg/login', ['email' => 'so-talents@iso.test', 'password' => 'senha-talents']);
        $this->assertGuest();
    }

    public function test_error_pages_stay_clean(): void
    {
        config(['app.debug' => false]);

        $response = $this->get('/passeg/nao-existe');
        $response->assertNotFound();
        foreach (['Stack trace', 'QueryException', 'An Error Occurred'] as $leak) {
            $this->assertStringNotContainsString($leak, (string) $response->getContent());
        }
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
