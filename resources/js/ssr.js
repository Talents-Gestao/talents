import { pageTitle, renderRoot } from '@/appRoot';
import { createZiggyRelativeVue } from '@/plugins/ziggyRelative';
import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { createSSRApp } from 'vue';
import { renderToString } from 'vue/server-renderer';

/**
 * Processo Node do SSR (`php artisan inertia:start-ssr`, porta 13714).
 *
 * Só as páginas públicas passam por aqui: o Laravel (PublicPagesSsrGateway) envia apenas os
 * componentes de App\Support\Landing\PublicPages::ssrComponents(), e esta lista precisa ser a
 * mesma (o teste PublicPagesSsrTest confere). O resto do app segue renderizado no navegador.
 */
const pages = import.meta.glob([
    './Pages/Welcome.vue',
    './Pages/ParaEmpresas.vue',
    './Pages/ParaPessoas.vue',
    './Pages/Nr1.vue',
    './Pages/DiagnosticoComportamental.vue',
    './Pages/ContratacaoTalentos.vue',
    './Pages/DirecionamentoEstrategico.vue',
    './Pages/NossosClientes.vue',
    './Pages/Sobre.vue',
    './Pages/Contato.vue',
    './Pages/PoliticaPrivacidade.vue',
]);

createServer((page) => {
    // Lista de rotas do Ziggy enviada pelo Laravel só para o servidor; não vai para o data-page.
    const ziggy = page.ziggy;
    delete page.ziggy;

    return createInertiaApp({
        page,
        render: renderToString,
        title: pageTitle,
        resolve: (name) => {
            const load = pages[`./Pages/${name}.vue`];
            if (!load) {
                throw new Error(`Página sem SSR: ${name}`);
            }

            return load();
        },
        setup({ App, props, plugin }) {
            return createSSRApp({
                render: () => renderRoot(App, props),
            })
                .use(plugin)
                .use(createZiggyRelativeVue(ziggy));
        },
    });
});
