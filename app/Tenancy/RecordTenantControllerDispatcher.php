<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Contracts\Container\Container;
use Illuminate\Routing\Contracts\ControllerDispatcher as ControllerDispatcherContract;
use Illuminate\Routing\ControllerDispatcher;
use Illuminate\Routing\Route;

/**
 * Despacho dos controllers: requisição marcada por {@see Middleware\ActAsRecordTenant} executa a ação (e monta a
 * resposta) no inquilino dos dados ({@see RecordTenantContext::act()}); as demais, como sempre.
 */
final class RecordTenantControllerDispatcher implements ControllerDispatcherContract
{
    private readonly ControllerDispatcher $inner;

    public function __construct(private readonly Container $container)
    {
        $this->inner = new ControllerDispatcher($container);
    }

    public function dispatch(Route $route, $controller, $method)
    {
        $request = $this->container->make('request');
        $key = $request->attributes->get(RecordTenantContext::ATTRIBUTE);
        if (! is_string($key)) {
            return $this->inner->dispatch($route, $controller, $method);
        }

        return $this->container->make(RecordTenantContext::class)
            ->act($request, $key, fn () => $this->inner->dispatch($route, $controller, $method));
    }

    public function getMiddleware($controller, $method)
    {
        return $this->inner->getMiddleware($controller, $method);
    }
}
