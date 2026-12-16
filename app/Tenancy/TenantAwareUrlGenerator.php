<?php

namespace App\Tenancy;

use Illuminate\Routing\UrlGenerator;

/**
 * Gerador de URLs ciente do prefixo do inquilino ("/passeg").
 *
 * - `route($nome, absolute: false)`: o Laravel devolve o caminho relativo ao base path (sem
 *   "/passeg"). No sistema esses caminhos vão para o navegador (href, props do Inertia), então o
 *   prefixo volta.
 * - `to()`/`redirect()`: um caminho que já começa com o prefixo não ganha o prefixo de novo
 *   (evita "/passeg/passeg/..." quando um caminho relativo vira redirect).
 *
 * No inquilino padrão (sem prefixo) o comportamento é o do Laravel.
 *
 * Com dados de outro inquilino em uso ({@see TenantManager::runData()}, a Talents agindo sobre um cliente da PASSEG):
 * as telas internas (rotas com login, fora do portal da empresa e do link do colaborador) continuam na raiz da
 * requisição, para links e redirecionamentos não levarem a equipe da Talents ao /passeg; as demais (públicas, portal,
 * redefinição de senha, convites) são do inquilino dos dados, porque vão para os clientes dele.
 */
class TenantAwareUrlGenerator extends UrlGenerator
{
    public function route($name, $parameters = [], $absolute = true)
    {
        $tenants = app(TenantManager::class);
        if ($tenants->inDataContext() && $this->isFrameRoute((string) $name)) {
            return $this->frameRoute($tenants, parent::route($name, $parameters, false), $absolute);
        }

        $url = parent::route($name, $parameters, $absolute);

        if ($absolute) {
            return $url;
        }

        $base = $this->tenantBasePath();
        if ($base === '' || $this->startsWithBase($url, $base)) {
            return $url;
        }

        return $base.'/'.ltrim($url, '/');
    }

    public function to($path, $extra = [], $secure = null)
    {
        $base = $this->tenantBasePath();
        if ($base !== '' && is_string($path) && ! $this->isValidUrl($path) && $this->startsWithBase('/'.ltrim($path, '/'), $base)) {
            $path = substr('/'.ltrim($path, '/'), strlen($base));
            $path = $path === '' ? '/' : $path;
        }

        return parent::to($path, $extra, $secure);
    }

    /** Tela interna da equipe: rota com login, fora do portal da empresa e do link do colaborador. */
    private function isFrameRoute(string $name): bool
    {
        $route = $this->routes->getByName($name);
        if ($route === null || str_starts_with($name, 'client.') || $name === 'nr1.jornada') {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:'))) {
                return true;
            }
        }

        return false;
    }

    /** Caminho gerado no inquilino dos dados levado para a raiz da moldura. */
    private function frameRoute(TenantManager $tenants, string $relative, bool $absolute): string
    {
        $dataBase = $tenants->current()->basePath();
        if ($dataBase !== '' && $this->startsWithBase($relative, $dataBase)) {
            $relative = substr($relative, strlen($dataBase));
        }
        $path = rtrim($tenants->frame()->basePath(), '/').'/'.ltrim($relative, '/');

        return $absolute ? ($tenants->frameRoot() ?? '').$path : $path;
    }

    private function tenantBasePath(): string
    {
        return app(TenantManager::class)->current()->basePath();
    }

    private function startsWithBase(string $path, string $base): bool
    {
        return $path === $base || str_starts_with($path, $base.'/') || str_starts_with($path, $base.'?');
    }
}
