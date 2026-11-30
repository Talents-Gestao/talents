<?php

namespace App\Support\Landing;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Páginas públicas da landing (sem login).
 *
 * Fonte única para: o sitemap (a data de `lastmod` vem da última alteração do componente
 * Inertia da página, resources/js/Pages/{component}.vue), o SSR (só estes componentes são
 * renderizados no servidor; ver PublicPagesSsrGateway e resources/js/ssr.js) e a prop `seo`
 * (URL canônica absoluta a partir do APP_URL).
 */
final class PublicPages
{
    /**
     * @var list<array{path: string, component: string, priority: string, changefreq: string}>
     */
    private const PAGES = [
        ['path' => '/', 'component' => 'Welcome', 'priority' => '1.0', 'changefreq' => 'weekly'],
        ['path' => '/para-empresas', 'component' => 'ParaEmpresas', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['path' => '/para-pessoas', 'component' => 'ParaPessoas', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['path' => '/nr-1', 'component' => 'Nr1', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['path' => '/diagnostico-comportamental', 'component' => 'DiagnosticoComportamental', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['path' => '/contratacao-de-talentos', 'component' => 'ContratacaoTalentos', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['path' => '/direcionamento-estrategico', 'component' => 'DirecionamentoEstrategico', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['path' => '/nossos-clientes', 'component' => 'NossosClientes', 'priority' => '0.7', 'changefreq' => 'monthly'],
        ['path' => '/sobre', 'component' => 'Sobre', 'priority' => '0.7', 'changefreq' => 'monthly'],
        ['path' => '/contato', 'component' => 'Contato', 'priority' => '0.7', 'changefreq' => 'yearly'],
        ['path' => '/politica-de-privacidade', 'component' => 'PoliticaPrivacidade', 'priority' => '0.3', 'changefreq' => 'yearly'],
    ];

    /**
     * @return list<array{path: string, component: string, priority: string, changefreq: string}>
     */
    public static function all(): array
    {
        return self::PAGES;
    }

    /**
     * Componentes Inertia renderizados no servidor (SSR).
     *
     * @return list<string>
     */
    public static function ssrComponents(): array
    {
        return array_column(self::PAGES, 'component');
    }

    /**
     * Resposta Inertia de uma página pública, com a prop `seo` (URL do site e canônica).
     */
    public static function render(string $component): Response
    {
        $page = collect(self::PAGES)->firstWhere('component', $component)
            ?? throw new InvalidArgumentException("Página pública desconhecida: {$component}");

        return Inertia::render($component, [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'seo' => [
                'siteUrl' => self::baseUrl(),
                'canonical' => self::absoluteUrl($page['path']),
            ],
        ]);
    }

    public static function baseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public static function absoluteUrl(string $path): string
    {
        return self::baseUrl().($path === '/' ? '/' : $path);
    }

    /**
     * Data da última alteração do componente da página (formato W3C, Y-m-d).
     */
    public static function lastModified(string $component): string
    {
        $file = resource_path("js/Pages/{$component}.vue");
        $mtime = is_file($file) ? filemtime($file) : false;

        return ($mtime ? Carbon::createFromTimestamp($mtime) : now())
            ->timezone('America/Sao_Paulo')
            ->toDateString();
    }
}
