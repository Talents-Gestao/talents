<?php

namespace Tests\Feature\Landing;

use App\Support\Landing\PublicPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A home (`/`) é uma página estática em Blade (resources/views/landing/home.blade.php), fora do Inertia:
 * os assets ficam em public/landing, visitas Inertia recebem navegação completa e parâmetros antigos de
 * comparação/depuração não têm efeito.
 */
class LandingHomeTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY_PARAMS = [
        '?landing=classic',
        '?hero=a',
        '?hero=c',
        '?perf=1',
        '?tier=high',
        '?adapt=0',
    ];

    public function test_home_e_a_view_estatica_com_os_assets_definitivos(): void
    {
        $response = $this->get('/')->assertOk()->assertViewIs(PublicPages::HOME_VIEW);
        $html = (string) $response->getContent();

        $this->assertStringStartsWith('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('Ativar áudio', $html);
        $this->assertStringContainsString('/landing/video-ceo.webm', $html);
        $this->assertStringContainsString('/landing/video-ceo.mp4', $html);
        $this->assertStringContainsString('/landing/video-ceo-poster.jpg', $html);
        $this->assertStringContainsString('/landing/logos/', $html);
        $this->assertStringContainsString('https://wa.me/', $html);
        $this->assertStringContainsString('<a href="/login" class="nav-login">Entrar</a>', $html);
        $this->assertStringNotContainsString('assets/', $html);
        $this->assertStringNotContainsString('claude:search', $html);
        $this->assertStringNotContainsString('data-page=', $html, 'A home não é uma página Inertia.');

        // Cada vaga leva à Solides em nova aba; o favicon é estático.
        $this->assertSame(4, preg_match_all('#<a class="btn btn-wa" href="https://talents\.vagas\.solides\.com\.br/[^"]*" target="_blank" rel="noopener noreferrer">#', $html));
        $this->assertStringContainsString('https://talents.vagas.solides.com.br/vaga/963231', $html);
        $this->assertStringContainsString('/landing/favicon.svg?v=2', $html);
        preg_match_all('#/landing/[A-Za-z0-9_./-]+\.(?:webm|mp4|jpg|webp|svg|ico|png)#', $html, $assets);
        $this->assertNotEmpty($assets[0]);
        foreach (array_unique($assets[0]) as $asset) {
            $this->assertFileExists(public_path(ltrim($asset, '/')), "Asset da home ausente: {$asset}");
        }
    }

    public function test_visita_inertia_na_home_vira_navegacao_completa(): void
    {
        $this->get('/', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', rtrim(PublicPages::absoluteUrl('/'), '/'));
    }

    public function test_flags_antigas_da_landing_nao_existem_mais(): void
    {
        $this->assertNull(config('landing.hero_glass'));
        $this->assertNull(config('landing.redesign'));
        $this->assertNotEmpty(config('landing.interest_recipients'));
    }

    public function test_parametros_antigos_nao_tem_efeito(): void
    {
        $expected = $this->get('/')->assertOk()->getContent();

        foreach (self::LEGACY_PARAMS as $query) {
            $this->assertSame($expected, $this->get('/'.$query)->assertOk()->getContent(), "{$query} alterou a home");
        }
    }

    public function test_home_so_existe_na_talents(): void
    {
        $this->get('/passeg')->assertRedirect();
        $this->assertStringNotContainsString('Ativar áudio', (string) $this->get('/passeg')->getContent());
    }
}
