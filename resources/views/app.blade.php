<!DOCTYPE html>
{{-- Portal da empresa (white-label): só quando o workspace ativo é uma empresa com portal ativo, ou no login
     /entrar/{slug}; o /admin e a Equipe Talents nunca recebem (CompanyPortal::shareForRequest). --}}
{{-- Fora da Talents, ícone, descrição e Open Graph são os do inquilino, e não há manifest (o PWA é da Talents). --}}
@php($tenantMeta = \App\Tenancy\TenantBrand::current())
@php($tenantIcon = $tenantMeta['icon_url'] ?? $tenantMeta['logo_url'])
@php($brandPortal = str_starts_with((string) ($page['component'] ?? ''), 'Admin/') ? [] : ($page['props']['portal'] ?? []))
{{-- Inquilino com marca própria (ex.: /passeg): a marca dele vale em todas as telas, inclusive no admin;
     a marca de uma empresa cliente com portal ativo continua por cima no portal dela. --}}
@php($brandHex = ($brandPortal['primary_color'] ?? null) ?: \App\Tenancy\TenantBrand::themePrimary())
@php($brandSecondaryHex = ($brandPortal['primary_color'] ?? null) ? ($brandPortal['secondary_color'] ?? null) : \App\Tenancy\TenantBrand::themeSecondary())
{{-- Design system (neutros, raios, sombras): em todo o sistema, menos na landing e no login, que têm identidade própria. --}}
@php($uiScoped = ! in_array((string) ($page['component'] ?? ''), array_merge(['Welcome'], \App\Support\Landing\PublicPages::ssrComponents()), true) && ! str_starts_with((string) ($page['component'] ?? ''), 'Auth/'))
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($uiScoped) data-ui @endif @if (\App\Support\BrandTheme::secondaryVars($brandSecondaryHex) !== null) data-brand-secondary @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="{{ \App\Support\BrandTheme::themeColor($brandHex) ?? \App\Support\BrandPalette::hex(\App\Support\BrandPalette::ANCHOR) }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        @if ($tenantMeta['is_default'])
            <link rel="icon" href="/landing/favicon.ico?v=3" sizes="16x16 32x32 48x48">
            <link rel="icon" href="/landing/favicon.svg?v=3" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/landing/apple-touch-icon.png?v=3">
            <link rel="manifest" href="{{ asset('build/manifest.webmanifest') }}">
        @elseif ($tenantIcon)
            <link rel="icon" href="{{ $tenantIcon }}">
            <link rel="apple-touch-icon" href="{{ $tenantIcon }}">
        @else
            {{-- Sem ícone próprio: evita o /favicon.ico da raiz, que é o da Talents. --}}
            <link rel="icon" href="data:,">
        @endif

        {{-- Páginas públicas (SSR): título, descrição, canônica, Open Graph e JSON-LD vêm do servidor Node. --}}
        @inertiaHead
        {{-- Sem SSR (área logada ou Node fora do ar): metadados padrão; o <title> é trocado no navegador. --}}
        @if (empty($__inertiaSsrResponse))
            <title inertia>{{ $tenantMeta['is_default'] ? config('app.name', 'Laravel') : $tenantMeta['name'] }}</title>
            @if ($tenantMeta['is_default'])
                <meta name="description" content="Talents — Consultoria estratégica em gestão de pessoas. Comportamento, liderança, cultura organizacional e desenvolvimento humano.">
                <meta property="og:site_name" content="Talents Gestão de Pessoas">
                <meta property="og:image" content="{{ rtrim(config('app.url'), '/') }}/images/logo.png">
            @else
                <meta name="description" content="{{ $tenantMeta['legal_name'] }}">
                <meta property="og:site_name" content="{{ $tenantMeta['legal_name'] }}">
                @if ($tenantMeta['logo_url'])
                    <meta property="og:image" content="{{ $tenantMeta['logo_url'] }}">
                @endif
            @endif
            <meta property="og:type" content="website">
            <meta name="twitter:card" content="summary_large_image">
        @endif

        <!-- Fonts (Montserrat local; ver @font-face em resources/css/fonts.css) -->
        <link rel="preload" href="{{ Vite::asset('resources/fonts/montserrat-latin-variable.woff2') }}" as="font" type="font/woff2" crossorigin>
        @if (($page['component'] ?? null) === 'Welcome')
            {{-- Hero da Home: a foto é o LCP; baixa já com o HTML. --}}
            <link rel="preload" href="/images/hero-home.webp" as="image" type="image/webp" fetchpriority="high">
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @if ($brandCss = \App\Support\BrandTheme::rootCss($brandHex, $brandSecondaryHex))
            <style id="brand-theme">{!! $brandCss !!}</style>
        @endif

        {{-- Google Analytics 4 só nas páginas públicas (nunca na área logada). --}}
        @if (in_array($page['component'] ?? null, \App\Support\Landing\PublicPages::ssrComponents(), true))
            @include('partials.ga4', ['autoPageView' => false])
        @endif
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
