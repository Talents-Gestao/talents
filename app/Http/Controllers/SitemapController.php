<?php

namespace App\Http\Controllers;

use App\Support\Landing\PublicPages;
use Illuminate\Http\Response;

/**
 * /sitemap.xml das páginas públicas.
 *
 * O XML é montado aqui, sem Blade: o compilador do Blade trata `<?xml ... ?>` como bloco PHP
 * cru e deixava a view quebrada (erro 500 "unexpected identifier version").
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach (PublicPages::all() as $page) {
            $lines[] = '  <url>';
            $lines[] = '    <loc>'.e(PublicPages::absoluteUrl($page['path'])).'</loc>';
            $lines[] = '    <lastmod>'.PublicPages::lastModified($page['component']).'</lastmod>';
            $lines[] = '    <changefreq>'.$page['changefreq'].'</changefreq>';
            $lines[] = '    <priority>'.$page['priority'].'</priority>';
            $lines[] = '  </url>';
        }

        $lines[] = '</urlset>';

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
