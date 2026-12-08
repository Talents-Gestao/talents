<?php

namespace Tests\Feature\Landing;

use App\Support\Landing\PublicPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Páginas e arquivos de confiança da landing: política de privacidade, llms.txt e GA4.
 */
class LandingTrustTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_politica_de_privacidade_e_publica_e_esta_no_sitemap(): void
    {
        $this->get('/politica-de-privacidade')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PoliticaPrivacidade'));

        $this->get('/sitemap.xml')->assertOk()->assertSee(PublicPages::absoluteUrl('/politica-de-privacidade'), false);
    }

    public function test_ga4_so_aparece_com_id_configurado_e_nas_paginas_publicas(): void
    {
        config(['services.google_analytics.measurement_id' => 'G-TESTE123']);

        // Páginas públicas Inertia (a home é estática, com o HTML do protótipo, e não leva a tag).
        $this->get('/sobre')->assertOk()
            ->assertSee('googletagmanager.com/gtag/js?id=G-TESTE123', false)
            ->assertSee("gtag('config', \"G-TESTE123\", { send_page_view: false });", false);

        $this->get('/login')->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_ga4_nao_renderiza_sem_id(): void
    {
        config(['services.google_analytics.measurement_id' => null]);

        $this->get('/sobre')->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_llms_txt_lista_todas_as_paginas_publicas(): void
    {
        $llms = file_get_contents(public_path('llms.txt'));

        $this->assertStringStartsWith('# Talents Gestão de Pessoas', $llms);
        foreach (PublicPages::all() as $page) {
            $url = 'https://talentsgestao.com'.($page['path'] === '/' ? '/' : $page['path']);
            $this->assertStringContainsString("({$url})", $llms, "llms.txt sem {$page['path']}");
        }
    }
}
