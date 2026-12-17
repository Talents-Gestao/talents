<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A verificação em duas etapas foi removida em 17/12/2026 (decisão de produto): sem etapa de código no login, sem
 * telas de inscrição/desafio/reset e sem step-up nas ações sensíveis do NR-1, que seguem só as permissões normais.
 */
class MfaRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_mfa_route_middleware_or_screen_is_left(): void
    {
        foreach (['mfa.enroll', 'mfa.enroll.confirm', 'mfa.codes', 'mfa.challenge', 'mfa.verify', 'mfa.recovery', 'mfa.settings', 'mfa.codes.regenerate', 'mfa.disable', 'admin.users.mfa.reset'] as $name) {
            $this->assertFalse(Route::has($name), "{$name} ainda existe");
        }
        $this->assertArrayNotHasKey('mfa', app('router')->getMiddleware());

        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                $this->assertFalse(is_string($middleware) && str_starts_with($middleware, 'mfa'), "{$route->uri()} ainda usa {$middleware}");
            }
        }

        $this->actingAs(User::factory()->talentsOwner()->create());
        foreach (['/mfa', '/mfa/inscricao', '/mfa/desafio', '/mfa/codigos'] as $uri) {
            $this->get($uri)->assertNotFound();
        }
    }

    public function test_login_has_no_code_step(): void
    {
        $user = User::factory()->talentsOwner()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertStringNotContainsString('/mfa', (string) $response->headers->get('Location'));
    }

    public function test_sensitive_nr1_actions_keep_only_their_normal_permissions(): void
    {
        $middleware = fn (string $name) => Route::getRoutes()->getByName($name)->gatherMiddleware();

        $this->assertContains('admin.can:nr1_dados_brutos,view', $middleware('admin.companies.surveys.raw-export.csv'));
        foreach (['admin.companies.surveys.raw-export.csv', 'admin.companies.surveys.documents.publish', 'admin.companies.surveys.internal-review.store', 'admin.companies.surveys.recalculate'] as $name) {
            $this->assertContains('super_admin', $middleware($name), "{$name} perdeu o super_admin");
        }
    }
}
