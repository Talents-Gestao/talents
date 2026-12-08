import ClientOnly from '@/Components/ClientOnly.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import SessionExpiryMonitor from '@/Components/SessionExpiryMonitor.vue';
import { Fragment, h } from 'vue';
import { orgName } from '@/utils/orgName';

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

/** Marca do portal da empresa (white-label) para a aba; null fora dele. Atualizada a cada página (app.js). */
let portalBrandName = null;

/** @param {Record<string, any>|undefined} props props da página Inertia */
export function syncPortalBrandName(props) {
    // `portal.name` só vem preenchido para quem está no portal da empresa ou no login /entrar/{slug}.
    portalBrandName = props?.portal?.name ? String(props.portal.name) : null;

    return portalBrandName;
}

/** Título da aba: no portal da empresa, «Página - Marca»; páginas que já citam a marca (ex.: landing) não ganham o sufixo. */
export function pageTitle(title) {
    const org = orgName();
    const brand = portalBrandName || org;

    if (!title) {
        return brand;
    }

    if (portalBrandName) {
        return `${title} - ${portalBrandName}`;
    }

    return title.toLowerCase().includes(org.toLowerCase()) ? title : `${title} - ${org}`;
}
