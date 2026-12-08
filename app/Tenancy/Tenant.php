<?php

namespace App\Tenancy;

/**
 * Um inquilino do sistema (ver config/tenants.php). O padrão é a Talents, na raiz do domínio; os demais vivem sob
 * um prefixo de caminho, com cookie, cache, disco e chave próprios. Os dados de todos ficam no mesmo banco,
 * separados por `tenant_key` (a chave do inquilino).
 */
final class Tenant
{
    /**
     * @param  array<string, mixed>  $brand
     */
    public function __construct(
        public readonly string $key,
        public readonly ?string $path,
        public readonly array $brand,
        public readonly bool $isDefault,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromConfig(string $key, array $config, bool $isDefault): self
    {
        $path = isset($config['path']) && is_string($config['path']) && trim($config['path'], '/') !== ''
            ? trim($config['path'], '/')
            : null;

        return new self(
            key: $key,
            path: $isDefault ? null : $path,
            brand: is_array($config['brand'] ?? null) ? $config['brand'] : [],
            isDefault: $isDefault,
        );
    }

    /** Prefixo de caminho com barra inicial ("/passeg") ou "" no inquilino padrão. */
    public function basePath(): string
    {
        return $this->path === null ? '' : '/'.$this->path;
    }

    public function name(): string
    {
        $name = $this->brand['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : $this->key;
    }

    public function legalName(): string
    {
        $name = $this->brand['legal_name'] ?? null;

        return is_string($name) && $name !== '' ? $name : $this->name();
    }
}
