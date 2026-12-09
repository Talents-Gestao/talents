<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\TenantModules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin de inquilino com módulos restritos (PASSEG: NR-1 e gestão das empresas): rota fora deles responde 404,
 * inclusive para o Owner; a Home de métricas não existe lá e leva à escolha da empresa no NR-1. Na Talents não faz nada.
 */
class RestrictTenantAdminModules
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! TenantModules::restricted()) {
            return $next($request);
        }

        $name = $request->route()?->getName();

        // Sem Home de métricas: a Home leva à primeira tela do inquilino (PASSEG: escolha da empresa no NR-1).
        if ($name === 'admin.dashboard' && ($home = TenantModules::homeRouteName()) !== null) {
            return redirect()->route($home);
        }

        if (! TenantModules::allowsAdminRoute($name)) {
            abort(404);
        }

        return $next($request);
    }
}
