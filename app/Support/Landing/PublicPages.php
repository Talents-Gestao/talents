<?php

namespace App\Support\Landing;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Páginas públicas da landing (sem login).
 *
 * Fonte única para: o sitemap (a data de `lastmod` vem da última alteração do arquivo da página:
 * a view Blade da home ou o componente Inertia resources/js/Pages/{component}.vue), o SSR (só os
 * componentes Inertia são renderizados no servidor; ver PublicPagesSsrGateway e resources/js/ssr.js)
 * e a prop `seo` (URL canônica absoluta a partir do APP_URL).
 *
 * A home (`/`) é uma página estática em Blade, fora do Inertia: links vindos de páginas Inertia
 * fazem navegação completa, e uma visita Inertia a `/` recebe 409 (Inertia::location).
 */
final class PublicPages
{
    public const HOME_VIEW = 'landing.home';

    /**
     * @var list<array{path: string, component: string|null, view?: string, priority: string, changefreq: string}>
     */
    private const PAGES = [
        ['path' => '/', 'component' => null, 'view' => self::HOME_VIEW, 'priority' => '1.0', 'changefreq' => 'weekly'],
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
     * @return list<array{path: string, component: string|null, view?: string, priority: string, changefreq: string}>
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
        return array_values(array_filter(array_column(self::PAGES, 'component')));
    }

    /**
     * Home estática. Visita Inertia (link <Link> ou redirecionamento depois de um POST Inertia) recebe
     * Inertia::location, e o navegador carrega a página inteira.
     */
    public static function home(Request $request): SymfonyResponse
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(self::absoluteUrl('/'));
        }

        return response()->view(self::HOME_VIEW);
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
     * Data da última alteração do arquivo da página (formato W3C, Y-m-d).
     *
     * @param  array{component: string|null, view?: string}  $page
     */
    public static function lastModified(array $page): string
    {
        $file = isset($page['view'])
            ? resource_path('views/'.str_replace('.', '/', $page['view']).'.blade.php')
            : resource_path("js/Pages/{$page['component']}.vue");
        $mtime = is_file($file) ? filemtime($file) : false;

        return ($mtime ? Carbon::createFromTimestamp($mtime) : now())
            ->timezone('America/Sao_Paulo')
            ->toDateString();
    }
}
