/**
 * Estado da hidratação do SSR (páginas públicas renderizadas no servidor).
 *
 * Enquanto o app hidrata o HTML do servidor, o primeiro render no navegador precisa ser
 * igual ao do servidor: em produção o Vue não corrige `class`/`style` divergentes na
 * hidratação. Componentes que medem a tela, detectam WebGL etc. consultam `isHydrating()`
 * no setup e adiam essas decisões para o `onMounted`.
 */
let hydrating = false;

export function setHydrating(value) {
    hydrating = Boolean(value);
}

export function isHydrating() {
    return hydrating;
}

/** No servidor (Node do SSR) ou hidratando: o setup não pode depender do navegador. */
export function mustMatchServerRender() {
    return typeof window === 'undefined' || hydrating;
}
