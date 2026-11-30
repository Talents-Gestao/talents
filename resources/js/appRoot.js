import ClientOnly from '@/Components/ClientOnly.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import SessionExpiryMonitor from '@/Components/SessionExpiryMonitor.vue';
import { Fragment, h } from 'vue';

/**
 * Raiz do app Inertia, comum ao navegador (app.js) e ao SSR (ssr.js): a mesma árvore nos dois
 * lados evita divergência na hidratação. Aviso de sessão e modal de confirmação só existem no
 * navegador (ClientOnly).
 */
export const appName = import.meta.env.VITE_APP_NAME || 'Talents';

export function renderRoot(App, props) {
    return h(Fragment, null, [
        h(App, props),
        h(ClientOnly, null, {
            default: () => [h(SessionExpiryMonitor), h(ConfirmModal)],
        }),
    ]);
}

/** Título da aba: páginas que já citam a marca (ex.: landing) não ganham o sufixo. */
export function pageTitle(title) {
    if (!title) {
        return appName;
    }

    return /talents/i.test(title) ? title : `${title} - ${appName}`;
}
