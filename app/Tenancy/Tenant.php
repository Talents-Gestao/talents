<?php

namespace App\Tenancy;

/**
 * Um inquilino do sistema (ver config/tenants.php). O padrão é a Talents, na raiz do domínio;
 * os demais têm banco, cookie, cache, disco e chave próprios e vivem sob um prefixo de caminho.
 */
final class Tenant
{
    /**
     * @param  array<string, mixed>  $brand
     */
    public function __construct(
        public readonly string $key,
        public readonly ?string $path,
        public readonly ?string $database,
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
            database: isset($config['database']) && is_string($config['database']) && $config['database'] !== ''
                ? $config['database']
                : null,
            brand: is_array($config['brand'] ?? null) ? $config['brand'] : [],
            isDefault: $isDefault,
        );
    }

    /** Prefixo de caminho com barra inicial ("/passeg") ou "" no inquilino padrão. */
    public function basePath(): string
    {
        return $this->path === null ? '' : '/'.$this->path;
    }

    /** Nome da conexão de banco do inquilino (o padrão usa a conexão padrão da aplicação). */
    public function connectionName(): string
    {
        return 'tenant_'.$this->key;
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
