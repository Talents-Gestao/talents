<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rotas que só existem na Talents (landing, leads, sitemap). No inquilino com prefixo, a raiz
 * leva ao login dele e as demais respondem 404.
 */
class OnlyInDefaultTenant
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tenants->current()->isDefault) {
            return $next($request);
        }

        if ($request->route()?->getName() === 'landing.home') {
            return redirect()->route(auth()->check() ? 'dashboard' : 'login');
        }

        abort(404);
    }
}
