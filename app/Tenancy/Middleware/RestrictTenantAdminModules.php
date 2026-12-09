<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\TenantModules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin de inquilino com módulos restritos (PASSEG: Clientes, NR-1 e Configuração): rota fora deles responde 404,
 * inclusive para o Owner; a Home de métricas não existe lá e leva a Clientes. Na Talents não faz nada.
 */
class RestrictTenantAdminModules
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! TenantModules::restricted()) {
            return $next($request);
        }

        $name = $request->route()?->getName();

        if ($name === 'admin.dashboard') {
            return redirect()->route('admin.companies.index');
        }

        if (! TenantModules::allowsAdminRoute($name)) {
            abort(404);
        }

        return $next($request);
    }
}
