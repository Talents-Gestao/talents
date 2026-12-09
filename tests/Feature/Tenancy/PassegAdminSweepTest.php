<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\User;
use App\Tenancy\TenantModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Fase B: todas as telas GET do admin (sem parâmetro na URL) abertas pelo Owner da PASSEG em
 * /passeg respondem como as mesmas telas da Talents abertas pelo Owner da Talents, e nenhuma traz
 * dado da Talents (nem a Talents traz dado da PASSEG).
 */
class PassegAdminSweepTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const TALENTS_MARKER = 'Cliente-Exclusivo-Da-Talents';

    private const PASSEG_MARKER = 'Cliente-Exclusivo-Da-PASSEG';

    public function test_every_admin_screen_works_in_passeg_without_talents_data(): void
    {
        Queue::fake();

        Company::query()->create(['name' => self::TALENTS_MARKER, 'is_active' => true]);
        $talentsOwner = User::factory()->talentsOwner()->mfaVerified()->create();

        $passegOwner = $this->inPasseg(function () {
            Company::query()->create(['name' => self::PASSEG_MARKER, 'is_active' => true]);

            return User::factory()->talentsOwner()->mfaVerified()->create();
        });

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true)
                && str_starts_with((string) $route->getName(), 'admin.')
                && ! str_contains($route->uri(), '{'));
        $this->assertGreaterThan(50, $routes->count());

        // No /passeg só existem Clientes, NR-1 e Configuração; as demais telas respondem 404 lá (PassegAdminModulesTest).
        $uris = $routes
            ->filter(fn (RoutingRoute $route) => $route->getName() !== 'admin.dashboard'
                && $this->inPasseg(fn () => TenantModules::allowsAdminRoute($route->getName())))
            ->map(fn (RoutingRoute $route) => '/'.ltrim($route->uri(), '/'))
            ->unique()
            ->values();

        $this->assertGreaterThan(5, $uris->count());

        $mismatches = [];
        foreach ($uris as $uri) {
            $talents = $this->actingAsMfa($talentsOwner)->get($uri);
            $passeg = $this->actingAsMfa($passegOwner)->get('/passeg'.$uri);

            if ($talents->getStatusCode() !== $passeg->getStatusCode()) {
                $mismatches[] = "{$uri}: Talents {$talents->getStatusCode()} × PASSEG {$passeg->getStatusCode()}";
            }
            // Página de erro (depuração) imprime o código do teste e o log de consultas do processo: não vale como saída.
            foreach (['Talents' => $talents, 'PASSEG' => $passeg] as $side => $response) {
                if ($response->getStatusCode() >= 500) {
                    $mismatches[] = "{$uri}: {$side} {$response->getStatusCode()} ".($response->exception?->getMessage() ?? '');
                }
            }
            if ($passeg->getStatusCode() < 500) {
                $this->assertStringNotContainsString(self::TALENTS_MARKER, (string) $passeg->getContent(), "Dado da Talents em /passeg{$uri}");
            }
            if ($talents->getStatusCode() < 500) {
                $this->assertStringNotContainsString(self::PASSEG_MARKER, (string) $talents->getContent(), "Dado da PASSEG em {$uri}");
            }

            if ($passeg->isRedirect()) {
                $location = (string) $passeg->headers->get('Location');
                if (str_starts_with($location, 'http')) {
                    $this->assertStringContainsString('/passeg', $location, "Redirect de /passeg{$uri} saiu do inquilino: {$location}");
                }
            }
        }

        $this->assertSame([], $mismatches);
    }
}
