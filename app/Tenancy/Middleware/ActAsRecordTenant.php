<?php

declare(strict_types=1);

namespace App\Tenancy\Middleware;

use App\Tenancy\RecordTenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registro de cliente da PASSEG aberto pela equipe da Talents ({@see RecordTenantContext}): marca a requisição com o
 * inquilino dos dados e resolve os parâmetros da rota nele. Roda depois do login e antes do SubstituteBindings
 * (prioridade em bootstrap/app.php); as demais checagens (super admin, permissões, módulos, MFA) seguem na Talents.
 */
class ActAsRecordTenant
{
    public function __construct(
        private readonly RecordTenantContext $context,
        private readonly Router $router,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $this->context->resolve($request);
        $this->context->rememberNr1($request, $key);
        $route = $request->route();
        if ($key === null || ! $route instanceof Route) {
            return $next($request);
        }

        $request->attributes->set(RecordTenantContext::ATTRIBUTE, $key);
        $this->context->pinUser($request->user());
        $this->context->bindRoute($this->router, $route, $key);

        return $next($request);
    }
}
