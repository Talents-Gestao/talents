/**
 * Tom da marca do inquilino para JS (gráficos, cores passadas por prop). O token é o tom da Talents sem o «#»
 * (`brandColor('632a7e')`), declarado no bloco brand-palette de resources/css/tokens.css; no inquilino, o <head>
 * já traz o equivalente na cor dele (App\Support\BrandPalette). Devolve #rrggbb, que as bibliotecas de gráfico
 * entendem; fora do navegador (SSR, testes), o próprio tom da Talents.
 */
export function brandColor(key, root = globalThis.document?.documentElement) {
    const k = String(key).replace(/^#/, '').toLowerCase();
    const raw = root && typeof getComputedStyle === 'function' ? getComputedStyle(root).getPropertyValue(`--brand-${k}`) : '';
    const channels = String(raw).trim().split(/\s+/).map(Number);
    if (channels.length === 3 && channels.every((c) => Number.isFinite(c) && c >= 0 && c <= 255)) {
        return `#${channels.map((c) => Math.round(c).toString(16).padStart(2, '0')).join('')}`;
    }

    return `#${k}`;
}

/** `rgb(var(--brand-…))` para estilos inline (SVG, :style). */
export function brandVar(key, alpha = null) {
    const k = String(key).replace(/^#/, '').toLowerCase();

    return alpha === null ? `rgb(var(--brand-${k}))` : `rgb(var(--brand-${k}) / ${alpha})`;
}
