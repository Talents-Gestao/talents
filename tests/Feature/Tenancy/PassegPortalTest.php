<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Fase C: portal da empresa, NR-1 e páginas públicas por token para os clientes da PASSEG.
 */
class PassegPortalTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    public function test_every_portal_screen_works_for_a_passeg_client_without_talents_data(): void
    {
        Queue::fake();

        $talentsCompany = Company::query()->create(['name' => 'Portal-Exclusivo-Da-Talents', 'is_active' => true]);
        $this->subscribeCompanyToNr1($talentsCompany);
        $talentsAdmin = User::factory()->companyAdmin($talentsCompany->id)->mfaVerified()->create(['company_id' => $talentsCompany->id]);

        $passegAdmin = $this->inPasseg(function () {
            $company = Company::query()->create(['name' => 'Portal-Exclusivo-Da-PASSEG', 'is_active' => true]);
            $this->subscribeCompanyToNr1($company);

            return User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id]);
        });

        $uris = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true)
                && (str_starts_with((string) $route->getName(), 'client.') || str_starts_with((string) $route->getName(), 'nr1.'))
                && ! str_contains($route->uri(), '{'))
            ->map(fn (RoutingRoute $route) => '/'.ltrim($route->uri(), '/'))
            // Já quebradas na Talents antes do inquilino (resource sem o método create no controller):
            // pendência registrada em docs/passeg-inquilino/progresso.md.
            ->reject(fn (string $uri) => in_array($uri, ['/client/departments/create', '/client/positions/create'], true))
            ->unique()
            ->values();

        $this->assertGreaterThan(30, $uris->count());

        $mismatches = [];
        foreach ($uris as $uri) {
            $talents = $this->actingAsMfa($talentsAdmin)->get($uri);
            $passeg = $this->actingAsMfa($passegAdmin)->get('/passeg'.$uri);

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
                $this->assertStringNotContainsString('Portal-Exclusivo-Da-Talents', (string) $passeg->getContent(), "Dado da Talents em /passeg{$uri}");
            }
            if ($talents->getStatusCode() < 500) {
                $this->assertStringNotContainsString('Portal-Exclusivo-Da-PASSEG', (string) $talents->getContent(), "Dado da PASSEG em {$uri}");
            }
        }

        $this->assertSame([], $mismatches);
    }

    public function test_passeg_client_portal_login_lives_under_the_prefix(): void
    {
        $this->inPasseg(fn () => Company::query()->create([
            'name' => 'Cliente da PASSEG', 'is_active' => true, 'portal_slug' => 'cliente-passeg', 'portal_enabled' => true,
        ]));

        $this->get('/passeg/entrar/cliente-passeg')->assertOk();
        // O mesmo slug não existe na Talents.
        $this->get('/entrar/cliente-passeg')->assertNotFound();
    }

    public function test_public_survey_token_opens_only_in_its_own_tenant(): void
    {
        $talentsToken = (string) $this->createSurveyFixture()->survey->public_token;
        $passegToken = $this->inPasseg(fn () => (string) $this->createSurveyFixture()->survey->public_token);

        $this->get("/pesquisa/{$talentsToken}")->assertOk();
        $this->get("/passeg/pesquisa/{$talentsToken}")->assertNotFound();

        $this->get("/passeg/pesquisa/{$passegToken}")->assertOk();
        $this->get("/pesquisa/{$passegToken}")->assertNotFound();
    }

    public function test_passeg_public_pages_carry_passeg_brand(): void
    {
        $passegToken = $this->inPasseg(fn () => (string) $this->createSurveyFixture()->survey->public_token);

        $this->get("/passeg/pesquisa/{$passegToken}")
            ->assertOk()
            ->assertSee('<title inertia>PASSEG', false)
            ->assertSee('brand-theme', false);
    }
}
