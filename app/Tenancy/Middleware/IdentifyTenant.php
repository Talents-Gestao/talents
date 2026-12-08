<?php

namespace App\Tenancy\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Primeiro middleware global: decide o inquilino pelo caminho (/passeg/...) e monta a requisição
 * sob o prefixo. Nas requisições reais o AppServiceProvider já fez isso antes do boot; aqui é
 * idempotente e cobre os testes (a aplicação já está de pé quando a requisição chega).
 *
 * No inquilino com prefixo, antes de qualquer acesso a banco (sessão, usuário):
 * - banco não provisionado (não existe ou sem migrations): 404, sem nunca cair no banco da Talents;
 * - raiz (/passeg ou /passeg/): vai ao painel, que leva ao login sem sessão. Resolvida aqui porque,
 *   com o cache de rotas (route:cache em produção), o roteador tira a barra final do caminho e a
 *   raiz do prefixo deixa de casar com a rota «/» (dava 405).
 */
class IdentifyTenant
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenants->identify($request);

        try {
            if (! $tenant->isDefault) {
                if (! $this->tenants->isAvailable($tenant)) {
                    abort(404);
                }

                if ($request->getPathInfo() === '/' && $request->isMethod('GET')) {
                    return redirect()->route('dashboard');
                }
            }

            return $next($request);
        } finally {
            if (app()->runningInConsole()) {
                // Requisição atendida dentro de um processo de console (testes): a mesma aplicação atende
                // várias requisições, então volta ao padrão. No PHP-FPM cada requisição é um processo novo.
                $this->tenants->switchTo($this->tenants->default());
            }
        }
    }
}
