<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defesa em profundidade (banco único): o usuário autenticado precisa ser do inquilino da requisição
 * (`users.tenant_key`). O provedor de autenticação já consulta sob o filtro do inquilino; se mesmo assim chegar um
 * usuário de outro inquilino (sessão, lembrar-me), a sessão é invalidada e a requisição segue como visitante.
 */
class EnsureUserBelongsToTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard();
        $user = $guard->hasUser() || $request->hasSession() ? $guard->user() : null;

        if ($user !== null && $user->getAttribute('tenant_key') !== TenantManager::currentKey()) {
            $guard->forgetUser();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }
        }

        return $next($request);
    }
}
