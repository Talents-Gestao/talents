<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * «Sair» no /passeg dava «419 PAGE EXPIRED» (o route('logout') do navegador perdia o prefixo e o POST ia ao /logout da
 * Talents com o token da PASSEG). Aqui o CSRF fica LIGADO (o TestCase o desliga) e conferimos, no servidor, que o
 * logout e os POSTs das telas passam com sessão autenticada e token válido, e que um lado não toca no outro.
 */
class PassegCsrfLogoutTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    protected function setUp(): void
    {
        parent::setUp();

        // Sessão em arquivo: a do driver array nasce de novo a cada troca de inquilino e perderia o token entre as requisições.
        config(['session.driver' => 'file']);

        // Volta o middleware desligado pelo TestCase, com a verificação real (o framework a pula em testes).
        $this->app->forgetInstance(ValidateCsrfToken::class);
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /**
     * Como o navegador: abre a tela de login do lado (cookie de sessão + cookie XSRF-TOKEN) e devolve os cookies e o
     * cabeçalho X-XSRF-TOKEN que o axios mandaria nos POSTs seguintes.
     *
     * @return array{cookies: array<string, string>, token: string}
     */
    private function browserSession(string $base): array
    {
        $response = $this->get($base.'/login');
        $response->assertOk();

        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }
        $this->assertArrayHasKey('XSRF-TOKEN', $cookies);

        return ['cookies' => $cookies, 'token' => $cookies['XSRF-TOKEN']];
    }

    /** POST com os cookies e o cabeçalho do navegador (cookies já cifrados pelo servidor: sem recifrar). */
    private function browserCall(array $session, string $method, string $uri, bool $withToken = true)
    {
        return $this->withUnencryptedCookies($session['cookies'])
            ->withHeaders($withToken ? ['X-XSRF-TOKEN' => $session['token'], 'X-Requested-With' => 'XMLHttpRequest'] : [])
            ->{strtolower($method)}($uri); // post/put/patch/delete aplicam os cabeçalhos; call() cru não
    }

    public function test_the_control_without_token_is_419_so_the_sweep_below_means_something(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $session = $this->browserSession('/passeg');

        $this->actingAsMfa($owner);
        $this->browserCall($session, 'POST', '/passeg/logout', withToken: false)->assertStatus(419);
    }

    public function test_logout_in_passeg_goes_to_passeg_login_and_only_touches_passeg_cookies(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $session = $this->browserSession('/passeg');

        $this->actingAsMfa($owner);
        $response = $this->browserCall($session, 'POST', '/passeg/logout');

        $response->assertRedirect('/passeg/login');

        $this->assertNotEmpty($response->headers->getCookies());
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertSame('/passeg', $cookie->getPath(), "Cookie {$cookie->getName()} fora do caminho da PASSEG.");
            if (str_contains($cookie->getName(), 'session')) {
                $this->assertSame('talents-session-passeg', $cookie->getName());
            }
        }
    }

    public function test_logout_in_talents_keeps_working_at_the_root_and_never_sets_passeg_cookies(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $session = $this->browserSession('');

        $this->actingAsMfa($owner);
        $response = $this->browserCall($session, 'POST', '/logout');

        $response->assertRedirect('/');
        $this->assertNotEmpty($response->headers->getCookies());
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertSame('/', $cookie->getPath());
            $this->assertStringNotContainsString('passeg', $cookie->getName());
        }
    }

    public function test_passeg_token_sent_to_the_talents_logout_is_refused_without_touching_either_session(): void
    {
        // O sintoma original: o navegador mandava o POST ao /logout (sem prefixo) com o token da PASSEG.
        $passegSession = $this->browserSession('/passeg');

        $this->browserCall($passegSession, 'POST', '/logout')->assertStatus(419);
    }

    public function test_user_menu_label_uses_the_tenant_name(): void
    {
        $passeg = $this->inPasseg(fn () => User::factory()->talentsOwner()->create());
        $talents = User::factory()->talentsOwner()->create();

        $this->assertSame('Administrador PASSEG', $this->inPasseg(fn () => $passeg->contextRole()->label()));
        $this->assertSame('Administrador Talents', $talents->contextRole()->label());
    }

    public function test_no_post_screen_of_passeg_answers_419_with_an_authenticated_session_and_valid_token(): void
    {
        Queue::fake();
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        $session = $this->browserSession('/passeg');
        $this->actingAsMfa($owner);

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) !== []
                && (str_starts_with($route->uri(), 'admin/')
                    || str_starts_with($route->uri(), 'client/')
                    || str_starts_with($route->uri(), 'nr1/'))
                && $route->uri() !== 'logout')
            ->values();

        $this->assertGreaterThan(40, $routes->count());

        $expired = [];
        foreach ($routes as $route) {
            $uri = '/passeg/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            $method = collect($route->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));

            if ($this->browserCall($session, $method, $uri)->getStatusCode() === 419) {
                $expired[] = "{$method} {$uri}";
            }
        }

        $this->assertSame([], $expired, "Rotas que deram 419 em /passeg com token válido:\n".implode("\n", $expired));
    }
}
