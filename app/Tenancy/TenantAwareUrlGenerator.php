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
 */
class TenantAwareUrlGenerator extends UrlGenerator
{
    public function route($name, $parameters = [], $absolute = true)
    {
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

    private function tenantBasePath(): string
    {
        return app(TenantManager::class)->current()->basePath();
    }

    private function startsWithBase(string $path, string $base): bool
    {
        return $path === $base || str_starts_with($path, $base.'/') || str_starts_with($path, $base.'?');
    }
}
