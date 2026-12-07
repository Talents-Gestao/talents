<?php

namespace App\Tenancy\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defesa em profundidade: o usuário autenticado precisa ter vindo do banco do inquilino da
 * requisição. Se não veio (sessão ou cookie de outro inquilino), a requisição segue como visitante.
 */
class EnsureUserBelongsToTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard();
        $user = $guard->hasUser() || $request->hasSession() ? $guard->user() : null;

        if ($user !== null && method_exists($user, 'getConnectionName')) {
            $connection = $user->getConnectionName() ?? DB::getDefaultConnection();
            if ($connection !== DB::getDefaultConnection()) {
                $guard->forgetUser();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                }
            }
        }

        return $next($request);
    }
}
