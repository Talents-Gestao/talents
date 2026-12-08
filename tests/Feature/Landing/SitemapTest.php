<?php

namespace Tests\Feature\Landing;

use App\Support\Landing\PublicPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /sitemap.xml respondia 500: a view Blade com `<?xml ... ?>` não compilava.
 * Agora o XML sai do SitemapController com as páginas públicas e `lastmod`.
 */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_retorna_xml_valido_com_as_paginas_publicas(): void
    {
        config(['app.url' => 'https://talentsgestao.com']);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'O sitemap não é um XML válido.');
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
        $this->assertCount(count(PublicPages::all()), $locs);

        foreach (['/', '/para-empresas', '/para-pessoas', '/nossos-clientes', '/sobre', '/contato', '/nr-1'] as $path) {
            $this->assertContains(PublicPages::absoluteUrl($path), $locs, "Faltou {$path} no sitemap.");
        }
        $this->assertContains('https://talentsgestao.com/', $locs);

        foreach ($xml->xpath('//s:url/s:lastmod') as $lastmod) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $lastmod);
        }
    }

    public function test_toda_pagina_do_sitemap_existe_e_responde(): void
    {
        $this->withoutVite();

        foreach (PublicPages::all() as $page) {
            $this->assertFileExists(isset($page['view'])
                ? resource_path('views/'.str_replace('.', '/', $page['view']).'.blade.php')
                : resource_path("js/Pages/{$page['component']}.vue"));
            $this->get($page['path'])->assertOk();
        }
    }

    public function test_robots_aponta_para_o_sitemap_absoluto(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Sitemap: https://talentsgestao.com/sitemap.xml', $robots);
    }
}
