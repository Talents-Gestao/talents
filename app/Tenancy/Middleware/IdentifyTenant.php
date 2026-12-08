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
 */
class IdentifyTenant
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenants->identify($request);

        $response = $next($request);

        if (app()->runningInConsole()) {
            // Requisição atendida dentro de um processo de console (testes): a mesma aplicação atende
            // várias requisições, então volta ao padrão. No PHP-FPM cada requisição é um processo novo.
            $this->tenants->switchTo($this->tenants->default());
        }

        return $response;
    }
}
