<?php

namespace App\Tenancy;

/**
 * Marca do inquilino corrente: nome, razão social, cores, logo, site e e-mail de contato.
 * Fonte única para telas, e-mails e documentos (nunca escrever «Talents» fixo onde a marca
 * depende do inquilino).
 */
final class TenantBrand
{
    /**
     * @return array{key: string, is_default: bool, base_path: string, name: string, legal_name: string, primary_color: string|null, secondary_color: string|null, logo_url: string|null, website: string|null, contact_email: string|null}
     */
    public static function current(): array
    {
        $tenant = app(TenantManager::class)->current();

        return self::for($tenant);
    }

    /**
     * @return array{key: string, is_default: bool, base_path: string, name: string, legal_name: string, primary_color: string|null, secondary_color: string|null, logo_url: string|null, website: string|null, contact_email: string|null}
     */
    public static function for(Tenant $tenant): array
    {
        $brand = $tenant->brand;
        $logo = self::string($brand['logo'] ?? null);

        return [
            'key' => $tenant->key,
            'is_default' => $tenant->isDefault,
            'base_path' => $tenant->basePath(),
            'name' => $tenant->name(),
            'legal_name' => $tenant->legalName(),
            'primary_color' => self::string($brand['primary_color'] ?? null),
            'secondary_color' => self::string($brand['secondary_color'] ?? null),
            'logo_url' => $logo !== null ? asset($logo) : null,
            'website' => self::string($brand['website'] ?? null),
            'contact_email' => self::string($brand['contact_email'] ?? null),
        ];
    }

    /** Cor principal para o tema das telas: só fora do inquilino padrão (a Talents usa o tema base). */
    public static function themePrimary(): ?string
    {
        $brand = self::current();

        return $brand['is_default'] ? null : $brand['primary_color'];
    }

    public static function themeSecondary(): ?string
    {
        $brand = self::current();

        return $brand['is_default'] ? null : $brand['secondary_color'];
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
