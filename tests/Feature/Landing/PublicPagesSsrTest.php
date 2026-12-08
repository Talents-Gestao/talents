<?php

namespace Tests\Feature\Landing;

use App\Support\Landing\PublicPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * SSR do Inertia só nas páginas públicas: o HTML do servidor traz título, descrição, canônica e
 * JSON-LD (vindos do Node) sem duplicar os metadados padrão do Blade. Área logada e Node fora do ar
 * seguem renderizados no navegador.
 */
class PublicPagesSsrTest extends TestCase
{
    use RefreshDatabase;

    private const SSR_URL = 'http://ssr.test:13714';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'app.url' => 'https://talentsgestao.com',
            'inertia.ssr.enabled' => true,
            'inertia.ssr.url' => self::SSR_URL,
            'inertia.ssr.ensure_bundle_exists' => false,
        ]);
    }

    private function fakeSsrServer(): void
    {
        Http::fake([
            self::SSR_URL.'/render' => Http::response([
                'head' => [
                    '<title inertia>Sobre a Talents</title>',
                    '<link rel="canonical" href="https://talentsgestao.com/sobre" inertia="canonical">',
                    '<script type="application/ld+json" inertia="jsonld-0">{"@type":"BreadcrumbList"}</script>',
                ],
                'body' => '<div id="app" data-page="{}"><h1>Consultoria estratégica em gestão de pessoas</h1></div>',
            ]),
        ]);
    }

    public function test_pagina_publica_sai_renderizada_pelo_servidor_sem_metadados_duplicados(): void
    {
        $this->fakeSsrServer();

        $html = $this->get('/sobre')->assertOk()->getContent();

        $this->assertStringContainsString('<h1>Consultoria estratégica em gestão de pessoas</h1>', $html);
        $this->assertStringContainsString('rel="canonical" href="https://talentsgestao.com/sobre"', $html);
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertSame(1, substr_count($html, '<title'), 'O HTML do SSR não pode ter dois <title>.');
        $this->assertSame(0, substr_count($html, '<meta name="description" content="Talents — Consultoria'));
    }

    public function test_node_recebe_rotas_do_ziggy_e_a_pagina_publica(): void
    {
        $this->fakeSsrServer();

        $this->get('/sobre?origem=teste')->assertOk();

        Http::assertSent(function (Request $request) {
            $page = $request->data();

            return $request->url() === self::SSR_URL.'/render'
                && $page['component'] === 'Sobre'
                && isset($page['ziggy']['routes']['landing.sobre'], $page['ziggy']['routes']['login'])
                && $page['ziggy']['location']['pathname'] === '/sobre'
                && $page['ziggy']['location']['search'] === '?origem=teste';
        });
    }

    public function test_area_logada_nao_passa_pelo_ssr(): void
    {
        Http::fake();

        $html = $this->get('/login')->assertOk()->getContent();

        Http::assertNothingSent();
        $this->assertStringContainsString('<title inertia>', $html);
        $this->assertStringContainsString('<div id="app" data-page=', $html);
    }

    public function test_node_fora_do_ar_cai_para_renderizacao_no_navegador(): void
    {
        Http::fake([self::SSR_URL.'/*' => Http::response('erro', 500)]);

        $html = $this->get('/sobre')->assertOk()->getContent();

        $this->assertStringContainsString('<title inertia>', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
        $this->assertStringContainsString('<div id="app" data-page=', $html);
    }

    public function test_pagina_publica_envia_canonica_absoluta(): void
    {
        config(['inertia.ssr.enabled' => false]);

        foreach (PublicPages::all() as $page) {
            if ($page['component'] === null) {
                continue; // Home estática (Blade), fora do Inertia.
            }
            $this->get($page['path'])->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->component($page['component'])
                ->where('seo.siteUrl', 'https://talentsgestao.com')
                ->where('seo.canonical', PublicPages::absoluteUrl($page['path'])));
        }
    }

    public function test_lista_do_ssr_js_e_a_mesma_das_paginas_publicas(): void
    {
        $ssr = file_get_contents(resource_path('js/ssr.js'));
        preg_match_all("#'\./Pages/([A-Za-z0-9/]+)\.vue'#", $ssr, $m);

        $this->assertEqualsCanonicalizing(PublicPages::ssrComponents(), $m[1]);
    }
}
