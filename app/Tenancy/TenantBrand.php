<?php

namespace App\Tenancy;

use App\Models\TenantBrandSetting;
use App\Support\BrandPalette;
use App\Support\BrandTheme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Marca do inquilino corrente: nome, razão social, cores, logo, site e e-mail de contato.
 * Fonte única para telas, e-mails e documentos (nunca escrever «Talents» fixo onde a marca
 * depende do inquilino).
 *
 * Padrão em config/tenants.php. Fora do inquilino padrão, o Owner ajusta a marca em Configuração → Marca
 * (`tenant_brand_settings`, campo vazio = padrão). A Talents nunca lê essa tabela: a marca dela é a do config.
 *
 * Logo: o enviado pelo Owner; senão o padrão do config (`brand.logo`, em public/, só se o arquivo existir); senão
 * nenhum (a barra mostra a inicial). `icon_url` é a versão quadrada do padrão (`brand.icon`, opcional) para a barra
 * recolhida; com logo enviado, não há ícone (nunca mistura o enviado com o padrão).
 */
final class TenantBrand
{
    private const CACHE_KEY = 'tenant_brand_settings';

    /** Paleta de e-mails e PDFs da Talents, exatamente a de antes do inquilino. */
    private const TALENTS_PALETTE = [
        'primary' => '#632a7e',
        'on_primary' => '#ffffff',
        'primary_text' => '#632a7e',
        'soft' => '#f7f2fa',
        'dark' => '#3f1d52',
        'page_bg' => '#f3f1f6',
        'border' => '#e4dfea',
        'muted_bg' => '#f7f5fa',
        'footer_strong' => '#3f3748',
        'footer' => '#5b5466',
    ];

    /**
     * @return array{key: string, is_default: bool, base_path: string, name: string, legal_name: string, primary_color: string|null, secondary_color: string|null, logo_url: string|null, icon_url: string|null, website: string|null, contact_email: string|null}
     */
    public static function current(): array
    {
        $tenant = app(TenantManager::class)->current();

        return self::for($tenant, $tenant->isDefault ? [] : self::overrides());
    }

    /**
     * @param  array<string, string|null>  $overrides  valores gravados pelo Owner (só do inquilino corrente)
     * @return array{key: string, is_default: bool, base_path: string, name: string, legal_name: string, primary_color: string|null, secondary_color: string|null, logo_url: string|null, icon_url: string|null, website: string|null, contact_email: string|null}
     */
    public static function for(Tenant $tenant, array $overrides = []): array
    {
        $brand = $tenant->brand;
        $pick = fn (string $key) => self::string($overrides[$key] ?? null) ?? self::string($brand[$key] ?? null);

        $uploadedLogo = self::string($overrides['logo_path'] ?? null);
        $configLogo = self::defaultAsset($tenant, 'logo');
        $configIcon = $uploadedLogo === null ? self::defaultAsset($tenant, 'icon') : null;

        return [
            'key' => $tenant->key,
            'is_default' => $tenant->isDefault,
            'base_path' => $tenant->basePath(),
            'name' => $pick('name') ?? $tenant->name(),
            'legal_name' => $pick('legal_name') ?? $tenant->legalName(),
            'primary_color' => $pick('primary_color'),
            'secondary_color' => $pick('secondary_color'),
            'logo_url' => match (true) {
                $uploadedLogo !== null => Storage::disk('public')->url($uploadedLogo),
                $configLogo !== null => asset($configLogo),
                default => null,
            },
            'icon_url' => $configIcon !== null ? asset($configIcon) : null,
            'website' => $pick('website'),
            'contact_email' => $pick('contact_email'),
        ];
    }

    public static function name(): string
    {
        return self::current()['name'];
    }

    public static function legalName(): string
    {
        return self::current()['legal_name'];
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

    /**
     * Cores de e-mails e PDFs (#rrggbb). Na Talents, as de sempre; no inquilino, derivadas da cor principal
     * com contraste AA (texto sobre a primária, links sobre branco) e cinzas neutros.
     *
     * @return array{primary: string, on_primary: string, primary_text: string, soft: string, dark: string, page_bg: string, border: string, muted_bg: string, footer_strong: string, footer: string}
     */
    public static function palette(): array
    {
        $brand = self::current();
        $vars = $brand['is_default'] ? null : BrandTheme::vars($brand['primary_color']);
        if ($vars === null) {
            return self::TALENTS_PALETTE;
        }

        return [
            'primary' => self::hex($vars['--primary']),
            'on_primary' => self::hex($vars['--on-primary']),
            'primary_text' => self::hex($vars['--primary-text']),
            'soft' => self::hex($vars['--talents-50']),
            'dark' => self::hex($vars['--talents-900']),
            'page_bg' => '#f3f4f6',
            'border' => '#e5e7eb',
            'muted_bg' => '#f9fafb',
            'footer_strong' => '#374151',
            'footer' => '#4b5563',
        ];
    }

    /**
     * Cabeçalho e botão dos e-mails (config `brand.email`): barra, logo que contrasta com ela (URL absoluta) e cor do
     * botão. A Talents usa o que está no config; no inquilino, o botão segue a cor principal dele, e um logo enviado
     * pelo Owner sai sobre a barra clara. Inquilino sem `brand.email` também cai na barra clara com o logo dele.
     *
     * @return array{bar_color: string, accent: string, on_accent: string, logo_url: string|null, logo_width: int, logo_height: int|null}
     */
    public static function email(): array
    {
        $tenant = app(TenantManager::class)->current();
        $brand = self::current();
        $config = is_array($tenant->brand['email'] ?? null) ? $tenant->brand['email'] : [];
        $palette = self::palette();

        $uploaded = ! $tenant->isDefault && self::string(self::overrides()['logo_path'] ?? null) !== null;
        $logo = $uploaded ? null : self::string($config['logo'] ?? null);

        return [
            'bar_color' => ($logo !== null ? self::string($config['bar_color'] ?? null) : null) ?? '#f4f6fa',
            'accent' => ($tenant->isDefault ? self::string($config['accent'] ?? null) : null) ?? $palette['primary'],
            'on_accent' => $palette['on_primary'],
            // Talents por url(), como sempre; inquilino por asset(), igual ao logo das telas.
            'logo_url' => match (true) {
                $logo === null => $brand['logo_url'],
                $tenant->isDefault => url($logo),
                default => asset($logo),
            },
            'logo_width' => $logo !== null ? (int) ($config['logo_width'] ?? 168) : 168,
            'logo_height' => $logo !== null && isset($config['logo_height']) ? (int) $config['logo_height'] : null,
        ];
    }

    /**
     * Tons de marca nos PDFs e e-mails → tom equivalente da marca do inquilino (na Talents, o próprio tom). As views
     * usam `$tenantBrand['doc']['4a2070']` (token de resources/css/tokens.css, sem o «#») no lugar do hex.
     *
     * @return array<string, string>
     */
    public static function documentColors(): array
    {
        return BrandPalette::current();
    }

    /** Logo como data URI para os PDFs (DomPDF), ou null quando o inquilino não tem logo (o PDF mostra o nome). */
    public static function logoDataUri(): ?string
    {
        $tenant = app(TenantManager::class)->current();
        $uploaded = $tenant->isDefault ? null : self::string(self::overrides()['logo_path'] ?? null);

        if ($uploaded !== null) {
            $disk = Storage::disk('public');
            if ($disk->exists($uploaded)) {
                return self::dataUri((string) $disk->get($uploaded));
            }
        }

        $configLogo = self::defaultAsset($tenant, 'logo');
        if ($configLogo === null) {
            return null;
        }

        $candidates = $tenant->isDefault
            // Locais históricos do logo da Talents (raiz do projeto, um nível acima e public/).
            ? [base_path('logo.png'), base_path('../logo.png'), public_path($configLogo), public_path('logo.png')]
            : [public_path($configLogo)];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $uri = self::dataUri((string) @file_get_contents($path));
                if ($uri !== null) {
                    return $uri;
                }
            }
        }

        return null;
    }

    /**
     * Remetente gravado na marca do inquilino corrente (nulo na Talents e quando não preenchido).
     *
     * @return array{from_name: string|null, reply_to: string|null}
     */
    public static function mailIdentity(): array
    {
        $overrides = app(TenantManager::class)->current()->isDefault ? [] : self::overrides();

        return [
            'from_name' => self::string($overrides['mail_from_name'] ?? null),
            'reply_to' => self::string($overrides['reply_to_email'] ?? null),
        ];
    }

    /**
     * Valores da tela de marca (Configuração → Marca): o gravado pelo Owner ou, vazio, o padrão do config.
     *
     * @return array<string, string|null>
     */
    public static function editable(): array
    {
        $tenant = app(TenantManager::class)->current();
        $overrides = self::overrides();
        $brand = self::for($tenant, $overrides);

        return [
            'name' => $brand['name'],
            'legal_name' => $brand['legal_name'],
            'primary_color' => $brand['primary_color'],
            'secondary_color' => $brand['secondary_color'],
            'website' => $brand['website'],
            'contact_email' => $brand['contact_email'],
            'mail_from_name' => self::string($overrides['mail_from_name'] ?? null),
            'reply_to_email' => self::string($overrides['reply_to_email'] ?? null),
            'logo_url' => $brand['logo_url'],
            'has_uploaded_logo' => self::string($overrides['logo_path'] ?? null) !== null,
        ];
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Arquivo padrão da marca (`brand.logo` ou `brand.icon`, relativo a public/). Na Talents, o valor do config como
     * sempre. Nos demais inquilinos, lido do config na hora e só quando o arquivo existe (o ícone é opcional).
     */
    private static function defaultAsset(Tenant $tenant, string $field): ?string
    {
        if ($tenant->isDefault) {
            return self::string($tenant->brand[$field] ?? null);
        }

        $path = self::string(config("tenants.tenants.{$tenant->key}.brand.{$field}"));

        return $path !== null && is_file(public_path($path)) ? $path : null;
    }

    /** @return array<string, string|null> */
    private static function overrides(): array
    {
        // Sem a tela de marca no inquilino (Configuração fora de tenants.*.allowed_modules, caso da PASSEG), a marca
        // vem só do config: um registro antigo da tabela não vale mais.
        if (! TenantModules::allowsAdminRoute('admin.settings.brand.update')) {
            return [];
        }

        try {
            return Cache::rememberForever(self::CACHE_KEY, fn (): array => TenantBrandSetting::query()->first()?->only([
                'name', 'legal_name', 'primary_color', 'secondary_color', 'logo_path', 'website', 'contact_email',
                'mail_from_name', 'reply_to_email',
            ]) ?? []);
        } catch (\Throwable) {
            // Banco indisponível ou migration da marca pendente: fica o padrão do config.
            return [];
        }
    }

    private static function dataUri(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        $info = @getimagesizefromstring($raw);
        $mime = $info['mime'] ?? null;
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($raw);
    }

    private static function hex(string $channels): string
    {
        return '#'.implode('', array_map(static fn (string $c) => sprintf('%02x', (int) $c), explode(' ', $channels)));
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
