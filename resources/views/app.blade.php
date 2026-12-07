<!DOCTYPE html>
{{-- Portal da empresa (white-label): só quando o workspace ativo é uma empresa com portal ativo, ou no login
     /entrar/{slug}; o /admin e a Equipe Talents nunca recebem (CompanyPortal::shareForRequest). --}}
@php($brandPortal = str_starts_with((string) ($page['component'] ?? ''), 'Admin/') ? [] : ($page['props']['portal'] ?? []))
{{-- Inquilino com marca própria (ex.: /passeg): a marca dele vale em todas as telas, inclusive no admin;
     a marca de uma empresa cliente com portal ativo continua por cima no portal dela. --}}
@php($brandHex = ($brandPortal['primary_color'] ?? null) ?: \App\Tenancy\TenantBrand::themePrimary())
@php($brandSecondaryHex = ($brandPortal['primary_color'] ?? null) ? ($brandPortal['secondary_color'] ?? null) : \App\Tenancy\TenantBrand::themeSecondary())
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if (\App\Support\BrandTheme::secondaryVars($brandSecondaryHex) !== null) data-brand-secondary @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="{{ \App\Support\BrandTheme::themeColor($brandHex) ?? '#632a7e' }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <link rel="icon" href="/pwa-icon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/pwa-icon.svg">
        <link rel="manifest" href="{{ asset('build/manifest.webmanifest') }}">

        {{-- Páginas públicas (SSR): título, descrição, canônica, Open Graph e JSON-LD vêm do servidor Node. --}}
        @inertiaHead
        {{-- Sem SSR (área logada ou Node fora do ar): metadados padrão; o <title> é trocado no navegador. --}}
        @if (empty($__inertiaSsrResponse))
            <title inertia>{{ \App\Tenancy\TenantBrand::current()['is_default'] ? config('app.name', 'Laravel') : \App\Tenancy\TenantBrand::current()['name'] }}</title>
            <meta name="description" content="Talents — Consultoria estratégica em gestão de pessoas. Comportamento, liderança, cultura organizacional e desenvolvimento humano.">
            <meta property="og:site_name" content="Talents Gestão de Pessoas">
            <meta property="og:type" content="website">
            <meta property="og:image" content="{{ rtrim(config('app.url'), '/') }}/images/logo.png">
            <meta name="twitter:card" content="summary_large_image">
        @endif

        <!-- Fonts (Figtree local; ver @font-face em resources/css/app.css) -->
        <link rel="preload" href="{{ Vite::asset('resources/fonts/figtree-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
        @if (($page['component'] ?? null) === 'Welcome')
            {{-- Hero da Home: o leiaute mede com Figtree 500/600 e a foto é o LCP; baixam já com o HTML. --}}
            <link rel="preload" href="{{ Vite::asset('resources/fonts/figtree-latin-500-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
            <link rel="preload" href="{{ Vite::asset('resources/fonts/figtree-latin-600-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
            <link rel="preload" href="/images/hero-home.webp" as="image" type="image/webp" fetchpriority="high">
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @if ($brandCss = \App\Support\BrandTheme::rootCss($brandHex, $brandSecondaryHex))
            <style id="brand-theme">{!! $brandCss !!}</style>
        @endif

        {{-- Google Analytics 4: só com GA_MEASUREMENT_ID e só nas páginas públicas (nunca na área logada).
             O page_view sai do app.js a cada navegação Inertia (inclusive a primeira). --}}
        @php($gaMeasurementId = config('services.google_analytics.measurement_id'))
        @if ($gaMeasurementId && in_array($page['component'] ?? null, \App\Support\Landing\PublicPages::ssrComponents(), true))
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($gaMeasurementId) }}"></script>
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag(){dataLayer.push(arguments);}
                gtag('js', new Date());
                gtag('config', @json($gaMeasurementId), { send_page_view: false });
            </script>
        @endif
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
