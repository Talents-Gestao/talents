{{-- Google Analytics 4: só com GA_MEASUREMENT_ID e só nas páginas públicas (nunca na área logada).
     $autoPageView: true na home estática (o próprio gtag envia o page_view); false nas páginas Inertia
     (o page_view sai do app.js a cada navegação, inclusive a primeira). --}}
@php($gaMeasurementId = config('services.google_analytics.measurement_id'))
@if ($gaMeasurementId)
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($gaMeasurementId) }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        @if ($autoPageView ?? false)
        gtag('config', @json($gaMeasurementId));
        @else
        gtag('config', @json($gaMeasurementId), { send_page_view: false });
        @endif
    </script>
@endif
