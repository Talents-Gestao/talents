import '../css/app.css';
import './bootstrap';

import { appName, pageTitle, renderRoot, syncPortalBrandName } from '@/appRoot';
import { isSessionExpiredHttpStatus, redirectToLoginExpired } from '@/utils/sessionExpiry';
import { recordAppNavigation } from '@/utils/navigationHistory';
import { setHydrating } from '@/utils/ssr';
import { registerSW } from 'virtual:pwa-register';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, createSSRApp } from 'vue';
import { ZiggyRelativeVue } from '@/plugins/ziggyRelative';
import { orgName, setOrgName } from '@/utils/orgName';
import { brandColor } from '@/utils/brandPalette';
import { usesDesignSystem } from '@/utils/uiScope';

let pendingVisitReplace = false;
let replaceNextNavigation = false;

router.on('before', (event) => {
    const visit = event.detail.visit;
    pendingVisitReplace = Boolean(visit?.replace);
    const method = String(visit?.method ?? 'get').toLowerCase();
    // Pós POST/PUT/PATCH/DELETE (ex.: salvar create), a página de destino substitui o formulário no histórico.
    if (['post', 'put', 'patch', 'delete'].includes(method)) {
        replaceNextNavigation = true;
    }
});

router.on('navigate', (event) => {
    document.documentElement.toggleAttribute('data-ui', usesDesignSystem(event.detail.page.component));

    // Aba do portal da empresa: «Painel - PASSEG». O <Head> da página pode ter rodado antes da troca de marca.
    if (syncPortalBrandName(event.detail.page.props)) {
        const brand = String(event.detail.page.props.portal.name);
        document.title = document.title.replace(new RegExp(` - ${appName}$`), ` - ${brand}`);
    }

    // GA4 (snippet do app.blade.php, só nas páginas públicas): um page_view por navegação.
    if (typeof window.gtag === 'function' && event.detail.page.props?.seo) {
        window.gtag('event', 'page_view', { page_location: window.location.href });
    }

    const replace = pendingVisitReplace || replaceNextNavigation;
    recordAppNavigation(event.detail.page.url, { replace });
    pendingVisitReplace = false;
    replaceNextNavigation = false;
});

router.on('exception', (event) => {
    const status = event.detail.response?.status;
    if (isSessionExpiredHttpStatus(status)) {
        event.preventDefault();
        redirectToLoginExpired();
    }
});

if (import.meta.env.DEV) {
    let clientNavStart = 0;
    router.on('start', () => {
        clientNavStart = performance.now();
        globalThis.__TALENTS_LAST_INERTIA_SERVER_MS = undefined;
    });
    router.on('finish', () => {
        const totalMs = Math.round(performance.now() - clientNavStart);
        const serverMs = globalThis.__TALENTS_LAST_INERTIA_SERVER_MS;
        console.info(`[Inertia] até concluir a visita no navegador: ${totalMs} ms`);
        if (typeof serverMs === 'number' && !Number.isNaN(serverMs)) {
            console.info(`[Inertia] processamento no servidor (PHP, header X-Inertia-Server-Ms): ${serverMs} ms`);
            console.info(
                '[Inertia] se o total no navegador for bem maior que o PHP, investigue rede, tamanho do JSON e renderização (Vite/Vue).',
            );
        } else {
            console.info('[Inertia] sem header de tempo do servidor — defina APP_DEBUG=true no .env para medição completa.');
        }
    });
}

if (import.meta.env.PROD) {
    registerSW({ immediate: true });
} else if ('serviceWorker' in navigator) {
    // Evita SW de builds anteriores bloquear HMR em desenvolvimento
    navigator.serviceWorker.getRegistrations().then((registrations) => {
        registrations.forEach((registration) => registration.unregister());
    });
}

createInertiaApp({
    title: pageTitle,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        recordAppNavigation(props.initialPage?.url ?? window.location.href);
        syncPortalBrandName(props.initialPage?.props);

        // Páginas públicas chegam renderizadas pelo SSR: hidrata o HTML do servidor.
        // As demais chegam com o #app vazio e montam do zero, como antes.
        const hydrate = el.hasChildNodes();

        const app = (hydrate ? createSSRApp : createApp)({
            render: () => renderRoot(App, props),
        })
            .use(plugin)
            .use(ZiggyRelativeVue);

        // Nome da organização do inquilino nos rótulos («Equipe {{ $org }}»): Talents na raiz, PASSEG em /passeg.
        // Fixo durante a sessão da página: o inquilino é decidido pelo prefixo da URL.
        setOrgName(props.initialPage?.props?.tenant?.name);
        app.config.globalProperties.$org = orgName();
        // Logo da organização: a da Talents só na Talents; no inquilino, a dele (ou nenhuma → nome em texto).
        const tenantProps = props.initialPage?.props?.tenant ?? {};
        app.config.globalProperties.$orgLogo = tenantProps.logo_url || (tenantProps.is_default === false ? null : '/images/logo.png');

        setHydrating(hydrate);
        try {
            return app.mount(el);
        } finally {
            setHydrating(false);
        }
    },
    progress: {
        // Cor da marca do inquilino (token --brand-632a7e, já injetado no <head>).
        color: brandColor('632a7e'),
    },
});
