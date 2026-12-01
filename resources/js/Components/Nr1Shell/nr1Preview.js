/**
 * Prévia «Ver como o cliente» do painel NR-1 (só Talents): regras puras, sem DOM, testadas em tests/JavaScript.
 */

export const PREVIEW_BLOCKED_MESSAGE = 'Ação desabilitada na pré-visualização';
export const PREVIEW_UNPUBLISHED_MESSAGE = 'O cliente ainda não vê esta seção: os resultados ficam visíveis só após a publicação.';

/** Largura do quadro «Celular» (px). */
export const PREVIEW_PHONE_WIDTH = 390;

/** Tela de uma seção a partir do payload do servidor (a mesma escolha da página e da prévia). */
export function sectionView(section) {
    if (!section) return null;
    if (section.overview) return 'overview';
    if (section.campaign) return 'campaign';
    if (section.results) return 'results';
    if (section.plan) return 'plan';
    if (section.documents) return 'documents';
    if (section.opportunities) return 'opportunities';
    if (section.journey) return 'journey';

    return null;
}

/**
 * Abas da prévia na ordem da sidebar do cliente: as chaves vêm dos links da prévia (servidor), os rótulos do menu do
 * painel. A aba inicial é a seção atual (ou a primeira, se a atual não existe para o cliente).
 *
 * @param {Record<string, string>|null} links
 * @param {Array<{key: string, label: string}>} menu
 * @param {string} current
 */
export function previewTabs(links, menu, current) {
    const keys = Object.keys(links ?? {});
    const tabs = keys.map((key) => ({ key, url: links[key], label: menu.find((item) => item.key === key)?.label ?? key }));
    const initial = keys.includes(current) ? current : (keys[0] ?? null);

    return { tabs, initial };
}

/** A seção atual tem prévia (botão «Ver como o cliente» no cabeçalho). */
export function canPreview(links, current) {
    return Boolean(links && Object.prototype.hasOwnProperty.call(links, current));
}

/**
 * O clique dispara uma ação (navegar, baixar, enviar)? Link com href (menos âncora da própria página), botão de envio
 * ou elemento marcado com data-preview-action. Botões de interface (abrir accordion, trocar aba, abrir ajuda) seguem.
 *
 * @param {{tag: string, href?: string|null, type?: string|null, action?: boolean}} el
 */
export function isPreviewAction({ tag, href = null, type = null, action = false }) {
    if (action) return true;
    const name = String(tag).toLowerCase();
    if (name === 'a') return Boolean(href) && !String(href).startsWith('#');
    if (name === 'button' || name === 'input') return String(type ?? '').toLowerCase() === 'submit';

    return false;
}

/** Passo do teclado nas abas (setas, Home e End), circular. */
export function nextTabIndex(index, total, key) {
    if (total <= 0) return -1;
    if (key === 'ArrowRight') return (index + 1) % total;
    if (key === 'ArrowLeft') return (index - 1 + total) % total;
    if (key === 'Home') return 0;
    if (key === 'End') return total - 1;

    return index;
}
