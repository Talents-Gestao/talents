<?php

namespace App\Support\Landing;

use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;
use Tighten\Ziggy\Ziggy;

/**
 * SSR do Inertia só para as páginas públicas (PublicPages::ssrComponents()).
 *
 * As áreas logadas (admin, portal, NR-1) seguem renderizadas no navegador: não vão ao
 * processo Node nem dependem dele. Se o Node estiver fora do ar, o HttpGateway devolve
 * null e a página pública também cai para a renderização no navegador.
 *
 * O Node não tem o `@routes` do Blade: a lista de rotas do Ziggy vai junto do payload em
 * `ziggy` (o ssr.js tira a chave antes de renderizar, e ela não chega ao `data-page`).
 */
class PublicPagesSsrGateway extends HttpGateway
{
    /**
     * @param  array<string, mixed>  $page
     */
    public function dispatch(array $page): ?Response
    {
        if (! in_array($page['component'] ?? null, PublicPages::ssrComponents(), true)) {
            return null;
        }

        $request = request();

        $page['ziggy'] = [
            ...(new Ziggy)->toArray(),
            'location' => [
                'host' => $request->getHttpHost(),
                'pathname' => $request->getPathInfo(),
                'search' => ($query = $request->getQueryString()) ? '?'.$query : '',
            ],
        ];

        return parent::dispatch($page);
    }
}
